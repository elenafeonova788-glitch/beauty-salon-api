<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Недельное расписание мастера.
 *
 * @property int $id
 * @property int $master_id
 * @property int $day_of_week
 * @property string $start_time
 * @property string $end_time
 * @property string|null $break_start
 * @property string|null $break_end
 * @property string $created_at
 * @property string $updated_at
 */
class MasterSchedule extends BaseActiveRecord
{
    public const DAYS = [
        1 => 'Понедельник',
        2 => 'Вторник',
        3 => 'Среда',
        4 => 'Четверг',
        5 => 'Пятница',
        6 => 'Суббота',
        7 => 'Воскресенье',
    ];

    public static function tableName(): string
    {
        return 'master_schedules';
    }

    public function rules(): array
    {
        return [
            [['day_of_week'], 'required', 'message' => 'Укажите день недели'],
            [['start_time'], 'required', 'message' => 'Укажите время начала'],
            [['end_time'], 'required', 'message' => 'Укажите время окончания'],
            [['master_id'], 'required'],
            [['master_id', 'day_of_week'], 'integer', 'message' => '{attribute} должен быть числом'],
            [['master_id'], 'exist', 'targetClass' => Master::class, 'targetAttribute' => 'id', 'message' => 'Мастер не найден'],
            [['day_of_week'], 'in', 'range' => array_keys(self::DAYS), 'message' => 'День недели должен быть от 1 (понедельник) до 7 (воскресенье)'],
            [['start_time', 'end_time', 'break_start', 'break_end'], 'match', 'pattern' => '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', 'message' => 'Время должно быть в формате ЧЧ:ММ'],
            [
                ['end_time'],
                'compare',
                'compareAttribute' => 'start_time',
                'operator' => '>',
                'type' => 'string',
                'message' => 'Время окончания должно быть позже времени начала',
            ],
            [['break_start'], 'validateBreak'],
            [
                ['master_id', 'day_of_week'],
                'unique',
                'targetAttribute' => ['master_id', 'day_of_week'],
                'comboNotUnique' => 'Для мастера уже задано расписание на этот день',
            ],
        ];
    }

    /**
     * Проверяет корректность перерыва: обе границы заданы или обе пустые,
     * перерыв находится внутри рабочего интервала.
     */
    public function validateBreak(string $attribute, array|null $params = null): void
    {
        $start = $this->break_start;
        $end = $this->break_end;

        if ($start === null && $end === null) {
            return;
        }

        if ($start === null || $end === null) {
            $this->addError($attribute, 'Укажите время начала и окончания перерыва');

            return;
        }

        $timePattern = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

        // Формат проверяет отдельное правило match, здесь не дублируем ошибку.
        if (preg_match($timePattern, $start) !== 1 || preg_match($timePattern, $end) !== 1) {
            return;
        }

        if ($start >= $end) {
            $this->addError($attribute, 'Время окончания перерыва должно быть позже времени начала');
        }

        if ($this->start_time !== null && $start < $this->start_time) {
            $this->addError($attribute, 'Перерыв не может начинаться раньше начала рабочего дня');
        }

        if ($this->end_time !== null && $end > $this->end_time) {
            $this->addError($attribute, 'Перерыв не может заканчиваться позже окончания рабочего дня');
        }
    }

    public function attributeLabels(): array
    {
        return [
            'master_id' => 'Мастер',
            'day_of_week' => 'День недели',
            'start_time' => 'Время начала',
            'end_time' => 'Время окончания',
            'break_start' => 'Начало перерыва',
            'break_end' => 'Окончание перерыва',
        ];
    }

    public function getMaster(): ActiveQuery
    {
        return $this->hasOne(Master::class, ['id' => 'master_id']);
    }
}

