<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\Master;
use app\models\MasterSchedule;
use Yii;
use yii\db\IntegrityException;

/**
 * Мастера салона и их недельное расписание.
 *
 * Маршруты:
 *   GET /api/masters                    — список мастеров (гость, клиент);
 *   GET /api/masters/{id}/schedule      — расписание мастера (гость, клиент);
 *   PUT /api/masters/{id}/schedule      — изменение расписания (администратор).
 */
class MasterController extends ApiController
{
    public function behaviors(): array
    {
        return [
            'authenticator' => [
                'class' => BearerAuth::class,
                'only' => ['update-schedule'],
            ],
        ];
    }

    /**
     * GET /api/masters
     */
    public function actionIndex(): array
    {
        $masters = Master::find()
            ->where(['is_active' => 1])
            ->orderBy(['id' => SORT_ASC])
            ->all();

        $items = [];
        foreach ($masters as $master) {
            $items[] = [
                'id' => (int) $master->id,
                'name' => $master->name,
                'specialization' => $master->specialization,
            ];
        }

        return ['items' => $items];
    }

    /**
     * GET /api/masters/{id}/schedule
     *
     * Без параметра day_of_week возвращает все рабочие интервалы:
     *   {"master_id":3,"items":[{"day_of_week":1,"start_time":"09:00",...}, ...]}
     *
     * С параметром day_of_week — один интервал:
     *   {"master_id":3,"day_of_week":1,"start_time":"09:00","end_time":"18:00",...}
     */
    public function actionSchedule(int $id): array
    {
        $master = Master::findOne($id);
        if ($master === null) {
            return $this->errorResponse(404, 'master_not_found', 'Мастер не найден');
        }

        $dayParam = Yii::$app->request->get('day_of_week');

        if ($dayParam !== null && $dayParam !== '') {
            $day = $this->dayOfWeekOrNull($dayParam);
            if ($day === null) {
                return $this->errorResponse(
                    400,
                    'invalid_parameter',
                    'Параметр day_of_week должен быть числом от 1 до 7'
                );
            }

            $schedule = MasterSchedule::find()
                ->where(['master_id' => $id, 'day_of_week' => $day])
                ->one();

            if ($schedule === null) {
                return $this->errorResponse(404, 'schedule_not_found', 'Расписание на этот день не найдено');
            }

            return $this->formatSchedule($schedule);
        }

        $schedules = MasterSchedule::find()
            ->where(['master_id' => $id])
            ->orderBy(['day_of_week' => SORT_ASC])
            ->all();

        $items = [];
        foreach ($schedules as $schedule) {
            $items[] = $this->formatSchedule($schedule);
        }

        return [
            'master_id' => (int) $master->id,
            'items' => $items,
        ];
    }

    /**
     * PUT /api/masters/{id}/schedule
     *
     * Тело: day_of_week, start_time, end_time, при необходимости break_start и break_end.
     * Запись создаётся или обновляется по паре (master_id, day_of_week).
     */
    public function actionUpdateSchedule(int $id): array
    {
        $forbidden = $this->requireAdmin('Недостаточно прав для изменения расписания');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $master = Master::findOne($id);
        if ($master === null) {
            return $this->errorResponse(404, 'master_not_found', 'Мастер не найден');
        }

        $request = Yii::$app->request;

        $dayRaw = $request->post('day_of_week');
        if ($dayRaw === null || $dayRaw === '') {
            return $this->validationErrorResponse([
                'day_of_week' => ['Укажите день недели'],
            ]);
        }

        $day = $this->dayOfWeekOrNull($dayRaw);
        if ($day === null) {
            return $this->validationErrorResponse([
                'day_of_week' => ['День недели должен быть числом от 1 до 7'],
            ]);
        }

        $schedule = MasterSchedule::find()
            ->where(['master_id' => $id, 'day_of_week' => $day])
            ->one();

        if ($schedule === null) {
            $schedule = new MasterSchedule();
            $schedule->master_id = $id;
            $schedule->day_of_week = $day;
        }

        $schedule->start_time = $this->normalizeTime($request->post('start_time'));
        $schedule->end_time = $this->normalizeTime($request->post('end_time'));
        $schedule->break_start = $this->normalizeTime($request->post('break_start'));
        $schedule->break_end = $this->normalizeTime($request->post('break_end'));

        if (!$schedule->validate()) {
            return $this->validationErrorResponse($schedule->getErrors());
        }

        try {
            if (!$schedule->save(false)) {
                return $this->errorResponse(500, 'internal_error', 'Не удалось сохранить расписание');
            }
        } catch (IntegrityException $e) {
            return $this->validationErrorResponse([
                'day_of_week' => ['Для мастера уже задано расписание на этот день'],
            ]);
        }

        return ['message' => 'Расписание обновлено'];
    }

    /**
     * Единый формат интервала расписания.
     */
    private function formatSchedule(MasterSchedule $schedule): array
    {
        return [
            'master_id' => (int) $schedule->master_id,
            'day_of_week' => (int) $schedule->day_of_week,
            'start_time' => $this->formatTime($schedule->start_time),
            'end_time' => $this->formatTime($schedule->end_time),
            'break_start' => $this->formatTime($schedule->break_start),
            'break_end' => $this->formatTime($schedule->break_end),
        ];
    }

    /**
     * "09:00:00" -> "09:00", null остаётся null.
     */
    private function formatTime(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return substr($value, 0, 5);
    }

    /**
     * Приводит время к виду ЧЧ:ММ:СС. Некорректную строку возвращает как есть,
     * чтобы её отловил валидатор модели.
     */
    private function normalizeTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches) === 1) {
            return $matches[1] . ':' . $matches[2] . ':00';
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $value) === 1) {
            return $value;
        }

        return $value;
    }

    /**
     * Возвращает номер дня 1–7 или null.
     */
    private function dayOfWeekOrNull(mixed $value): int|null
    {
        if (is_int($value)) {
            return isset(MasterSchedule::DAYS[$value]) ? $value : null;
        }

        if (is_string($value) && preg_match('/^[1-7]$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
