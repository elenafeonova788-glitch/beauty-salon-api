<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\Appointment;
use app\models\Master;
use app\models\MasterService;
use app\models\Service;
use app\models\User;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;
use Yii;
use yii\db\IntegrityException;

/**
 * Записи клиентов на услуги.
 *
 * Маршруты:
 *   GET  /api/appointments       — список записей (клиент — свои, админ — все);
 *   POST /api/appointments       — создание записи;
 *   PUT  /api/appointments/{id}  — изменение статуса (администратор).
 */
class AppointmentController extends ApiController
{
    /** Часовой пояс салона: в нём храним и отдаём дату/время записи. */
    private const TIMEZONE = 'Europe/Moscow';

    /** Максимальная длительность услуги по ТЗ, нужна для поиска пересечений. */
    private const MAX_SERVICE_DURATION = 480;

    public function behaviors(): array
    {
        return [
            'authenticator' => [
                'class' => BearerAuth::class,
            ],
        ];
    }

    /**
     * GET /api/appointments
     */
    public function actionIndex(): array
    {
        $user = $this->currentUser();

        $query = Appointment::find()
            ->orderBy(['appointment_at' => SORT_DESC, 'id' => SORT_DESC]);

        if ($user->role !== User::ROLE_ADMIN) {
            $query->andWhere(['user_id' => $user->id]);
        }

        $items = [];
        foreach ($query->all() as $appointment) {
            $items[] = $this->formatAppointment($appointment);
        }

        return ['items' => $items];
    }

    /**
     * POST /api/appointments
     *
     * Тело: master_id, service_id, appointment_at, comment (необязательно).
     */
    public function actionCreate(): array
    {
        $request = Yii::$app->request;
        $user = $this->currentUser();

        $errors = [];

        $master = null;
        $masterId = $this->positiveIntOrNull($request->post('master_id'));
        if ($masterId === null) {
            $errors['master_id'][] = 'Укажите мастера';
        } else {
            $master = Master::findOne($masterId);
            if ($master === null) {
                $errors['master_id'][] = 'Мастер не найден';
            } elseif ((int) $master->is_active !== 1) {
                $errors['master_id'][] = 'Мастер недоступен для записи';
            }
        }

        $service = null;
        $serviceId = $this->positiveIntOrNull($request->post('service_id'));
        if ($serviceId === null) {
            $errors['service_id'][] = 'Укажите услугу';
        } else {
            $service = Service::findOne($serviceId);
            if ($service === null) {
                $errors['service_id'][] = 'Услуга не найдена';
            } elseif (!$service->is_available) {
                $errors['service_id'][] = 'Услуга недоступна';
            }
        }

        if ($master !== null && $service !== null) {
            $offered = MasterService::find()
                ->where(['master_id' => $master->id, 'service_id' => $service->id])
                ->exists();

            if (!$offered) {
                $errors['service_id'][] = 'Выбранный мастер не оказывает эту услугу';
            }
        }

        $start = null;
        $rawAppointmentAt = $request->post('appointment_at');
        if (!is_scalar($rawAppointmentAt) || trim((string) $rawAppointmentAt) === '') {
            $errors['appointment_at'][] = 'Укажите дату и время записи';
        } else {
            $start = $this->parseDateTime((string) $rawAppointmentAt);
            if ($start === null) {
                $errors['appointment_at'][] = 'Дата и время должны быть в формате ISO 8601';
            } elseif ($start <= new DateTimeImmutable('now', $this->timeZone())) {
                $errors['appointment_at'][] = 'Дата и время записи должны быть в будущем';
            }
        }

        $rawComment = $request->post('comment');
        $comment = null;
        if (!is_scalar($rawComment) && $rawComment !== null) {
            $errors['comment'][] = 'Комментарий должен быть строкой';
        } elseif ($rawComment !== null) {
            $comment = trim((string) $rawComment);
            $comment = $comment === '' ? null : $comment;

            if ($comment !== null && mb_strlen($comment) > 500) {
                $errors['comment'][] = 'Комментарий не должен превышать 500 символов';
            }
        }

        if ($errors !== []) {
            return $this->validationErrorResponse($errors);
        }

        /** @var Master $master */
        /** @var Service $service */
        /** @var DateTimeImmutable $start */

        $appointment = new Appointment();
        $appointment->user_id = (int) $user->id;
        $appointment->master_id = (int) $master->id;
        $appointment->service_id = (int) $service->id;
        $appointment->appointment_at = $start->format('Y-m-d H:i:s');
        $appointment->comment = $comment;
        $appointment->status = Appointment::STATUS_NEW;

        if (!$appointment->validate()) {
            return $this->validationErrorResponse($appointment->getErrors());
        }

        $duration = (int) $service->duration;

        // Блокируем строку мастера, чтобы две одновременные заявки
        // не смогли занять один и тот же интервал.
        $transaction = Yii::$app->db->beginTransaction();

        try {
            Yii::$app->db->createCommand(
                'SELECT id FROM masters WHERE id = :id FOR UPDATE',
                [':id' => (int) $master->id]
            )->queryScalar();

            if ($this->hasConflict((int) $master->id, $start, $duration)) {
                $transaction->rollBack();

                return $this->errorResponse(
                    409,
                    'slot_unavailable',
                    'Выбранное время уже занято или недоступно'
                );
            }

            if (!$appointment->save(false)) {
                $transaction->rollBack();

                return $this->errorResponse(500, 'internal_error', 'Не удалось создать запись');
            }

            $transaction->commit();
        } catch (IntegrityException $e) {
            if ($transaction->getIsActive()) {
                $transaction->rollBack();
            }

            return $this->validationErrorResponse([
                'service_id' => ['Выбранный мастер не оказывает эту услугу'],
            ]);
        } catch (Throwable $e) {
            if ($transaction->getIsActive()) {
                $transaction->rollBack();
            }

            throw $e;
        }

        Yii::$app->response->statusCode = 201;

        return [
            'data' => [
                'id' => (int) $appointment->id,
                'status' => $appointment->status,
            ],
        ];
    }

    /**
     * PUT /api/appointments/{id}
     *
     * Тело: status (confirmed, completed или cancelled).
     */
    public function actionUpdate(int $id): array
    {
        $forbidden = $this->requireAdmin('Недостаточно прав для изменения статуса записи');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $appointment = Appointment::findOne($id);
        if ($appointment === null) {
            return $this->errorResponse(404, 'appointment_not_found', 'Запись не найдена');
        }

        $status = Yii::$app->request->post('status');
        $allowed = [
            Appointment::STATUS_CONFIRMED,
            Appointment::STATUS_COMPLETED,
            Appointment::STATUS_CANCELLED,
        ];

        if (!is_string($status) || !in_array($status, $allowed, true)) {
            return $this->validationErrorResponse([
                'status' => ['Допустимые значения: confirmed, completed или cancelled'],
            ]);
        }

        $appointment->status = $status;

        if (!$appointment->save(false)) {
            return $this->errorResponse(500, 'internal_error', 'Не удалось изменить статус записи');
        }

        return [
            'data' => [
                'id' => (int) $appointment->id,
                'status' => $appointment->status,
            ],
        ];
    }

    /**
     * Проверяет пересечение с активными записями мастера
     * с учётом длительности услуг.
     */
    private function hasConflict(int $masterId, DateTimeImmutable $start, int $durationMinutes): bool
    {
        $end = $start->modify('+' . max(0, $durationMinutes) . ' minutes');
        $windowStart = $start->modify('-' . self::MAX_SERVICE_DURATION . ' minutes');

        $rows = Appointment::find()
            ->select(['id', 'appointment_at', 'service_id'])
            ->where(['master_id' => $masterId])
            ->andWhere(['in', 'status', Appointment::ACTIVE_STATUSES])
            ->andWhere(['>=', 'appointment_at', $windowStart->format('Y-m-d H:i:s')])
            ->andWhere(['<', 'appointment_at', $end->format('Y-m-d H:i:s')])
            ->asArray()
            ->all();

        if ($rows === []) {
            return false;
        }

        $serviceIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['service_id'],
            $rows
        )));

        $durations = [];
        foreach (Service::find()->select(['id', 'duration'])->where(['id' => $serviceIds])->asArray()->all() as $service) {
            $durations[(int) $service['id']] = (int) $service['duration'];
        }

        foreach ($rows as $row) {
            $existingStart = $this->fromStorage($row['appointment_at']);
            $existingDuration = (int) ($durations[$row['service_id']] ?? 0);
            $existingEnd = $existingStart->modify('+' . $existingDuration . ' minutes');

            if ($start < $existingEnd && $end > $existingStart) {
                return true;
            }
        }

        return false;
    }

    private function formatAppointment(Appointment $appointment): array
    {
        return [
            'id' => (int) $appointment->id,
            'user_id' => (int) $appointment->user_id,
            'master_id' => (int) $appointment->master_id,
            'service_id' => (int) $appointment->service_id,
            'appointment_at' => $this->toIso($appointment->appointment_at),
            'status' => $appointment->status,
            'comment' => $appointment->comment,
        ];
    }

    private function timeZone(): DateTimeZone
    {
        return new DateTimeZone(self::TIMEZONE);
    }

    /**
     * Разбирает ISO 8601. Время без часового пояса считается московским.
     */
    private function parseDateTime(string $value): DateTimeImmutable|null
    {
        $value = trim($value);

        $pattern = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(\.\d{1,6})?(Z|[+-]\d{2}:?\d{2})?$/';
        if (preg_match($pattern, $value) !== 1) {
            return null;
        }

        $timeZone = $this->timeZone();

        try {
            if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $value) === 1) {
                $date = new DateTimeImmutable($value);
            } else {
                $date = new DateTimeImmutable($value, $timeZone);
            }
        } catch (Exception $e) {
            return null;
        }

        return $date->setTimezone($timeZone);
    }

    private function fromStorage(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, $this->timeZone());
    }

    private function toIso(string $value): string
    {
        return $this->fromStorage($value)->format('Y-m-d\TH:i:sP');
    }

    private function positiveIntOrNull(mixed $value): int|null
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $number = (int) $value;

            return $number > 0 ? $number : null;
        }

        return null;
    }
}
