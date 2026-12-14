<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Отзыв клиента по выполненной записи.
 *
 * @property int $id
 * @property int $user_id
 * @property int $appointment_id
 * @property int $rating
 * @property string $text
 * @property string $status
 * @property string $created_at
 * @property string $updated_at
 */
class Review extends BaseActiveRecord
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REJECTED = 'rejected';

    public static function tableName(): string
    {
        return 'reviews';
    }

    public function rules(): array
    {
        return [
            [['user_id'], 'required'],
            [['appointment_id'], 'required', 'message' => 'Укажите запись'],
            [['rating'], 'required', 'message' => 'Укажите оценку'],
            [['text'], 'required', 'message' => 'Напишите текст отзыва'],
            [['user_id', 'appointment_id', 'rating'], 'integer', 'message' => '{attribute} должен быть числом'],
            [['user_id'], 'exist', 'targetClass' => User::class, 'targetAttribute' => 'id', 'message' => 'Пользователь не найден'],
            [['appointment_id'], 'exist', 'targetClass' => Appointment::class, 'targetAttribute' => 'id', 'message' => 'Запись не найдена'],
            [['appointment_id'], 'unique', 'message' => 'Отзыв по этой записи уже создан'],
            [
                ['rating'],
                'integer',
                'min' => 1,
                'max' => 5,
                'message' => 'Оценка должна быть от 1 до 5',
                'tooSmall' => 'Оценка должна быть от 1 до 5',
                'tooBig' => 'Оценка должна быть от 1 до 5',
            ],
            [['text'], 'string', 'max' => 500, 'message' => 'Текст отзыва не должен превышать 500 символов'],
            [
                ['status'],
                'in',
                'range' => [self::STATUS_PENDING, self::STATUS_PUBLISHED, self::STATUS_REJECTED],
                'message' => 'Допустимые значения: pending, published, rejected',
            ],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'user_id' => 'Клиент',
            'appointment_id' => 'Запись',
            'rating' => 'Оценка',
            'text' => 'Текст отзыва',
            'status' => 'Статус',
        ];
    }

    public function getUser(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getAppointment(): ActiveQuery
    {
        return $this->hasOne(Appointment::class, ['id' => 'appointment_id']);
    }
}

