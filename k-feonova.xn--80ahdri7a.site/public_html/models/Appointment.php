<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Запись клиента на услугу.
 *
 * @property int $id
 * @property int $user_id
 * @property int $master_id
 * @property int $service_id
 * @property string $appointment_at
 * @property string|null $comment
 * @property string $status
 * @property string $created_at
 * @property string $updated_at
 */
class Appointment extends BaseActiveRecord
{
    public const STATUS_NEW = 'new';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Статусы, при которых запись занимает время мастера. */
    public const ACTIVE_STATUSES = [self::STATUS_NEW, self::STATUS_CONFIRMED];

    public static function tableName(): string
    {
        return 'appointments';
    }

    public function rules(): array
    {
        return [
            [['user_id'], 'required'],
            [['master_id'], 'required', 'message' => 'Укажите мастера'],
            [['service_id'], 'required', 'message' => 'Укажите услугу'],
            [['appointment_at'], 'required', 'message' => 'Укажите дату и время записи'],
            [['user_id', 'master_id', 'service_id'], 'integer', 'message' => '{attribute} должен быть числом'],
            [['user_id'], 'exist', 'targetClass' => User::class, 'targetAttribute' => 'id', 'message' => 'Пользователь не найден'],
            [['master_id'], 'exist', 'targetClass' => Master::class, 'targetAttribute' => 'id', 'message' => 'Мастер не найден'],
            [['service_id'], 'exist', 'targetClass' => Service::class, 'targetAttribute' => 'id', 'message' => 'Услуга не найдена'],
            [['appointment_at'], 'safe'],
            [['comment'], 'string', 'max' => 500, 'message' => 'Комментарий не должен превышать 500 символов'],
            [
                ['status'],
                'in',
                'range' => [
                    self::STATUS_NEW,
                    self::STATUS_CONFIRMED,
                    self::STATUS_COMPLETED,
                    self::STATUS_CANCELLED,
                ],
                'message' => 'Допустимые значения: new, confirmed, completed, cancelled',
            ],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'user_id' => 'Клиент',
            'master_id' => 'Мастер',
            'service_id' => 'Услуга',
            'appointment_at' => 'Дата и время записи',
            'comment' => 'Комментарий',
            'status' => 'Статус',
        ];
    }

    public function getUser(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getMaster(): ActiveQuery
    {
        return $this->hasOne(Master::class, ['id' => 'master_id']);
    }

    public function getService(): ActiveQuery
    {
        return $this->hasOne(Service::class, ['id' => 'service_id']);
    }

    public function getReview(): ActiveQuery
    {
        return $this->hasOne(Review::class, ['appointment_id' => 'id']);
    }
}

