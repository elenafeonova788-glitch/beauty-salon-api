<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Услуга салона.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string|null $description
 * @property string|float $price
 * @property int $duration
 * @property bool|int $is_available
 * @property string $created_at
 * @property string $updated_at
 */
class Service extends BaseActiveRecord
{
    public static function tableName(): string
    {
        return 'services';
    }

    public function rules(): array
    {
        return [
            [['category_id', 'name', 'price', 'duration'], 'required'],
            [['category_id'], 'integer'],
            [['category_id'], 'exist', 'targetClass' => Category::class, 'targetAttribute' => 'id', 'message' => 'Категория не найдена'],
            [['name'], 'string', 'max' => 100],
            [['description'], 'string'],
            [['price'], 'number', 'min' => 0.01, 'message' => 'Цена должна быть положительной'],
            [['duration'], 'integer', 'min' => 15, 'max' => 480],
            [['duration'], 'in', 'range' => range(15, 480, 15), 'message' => 'Длительность должна быть от 15 до 480 минут с шагом 15 минут'],
            [['is_available'], 'boolean'],
            [
                ['name'],
                'unique',
                'targetAttribute' => ['category_id', 'name'],
                'comboNotUnique' => 'Услуга с таким названием уже есть в выбранной категории',
            ],
        ];
    }

    public function getCategory(): ActiveQuery
    {
        return $this->hasOne(Category::class, ['id' => 'category_id']);
    }

    public function getMasterServices(): ActiveQuery
    {
        return $this->hasMany(MasterService::class, ['service_id' => 'id']);
    }

    public function getMasters(): ActiveQuery
    {
        return $this->hasMany(Master::class, ['id' => 'master_id'])->via('masterServices');
    }

    public function getAppointments(): ActiveQuery
    {
        return $this->hasMany(Appointment::class, ['service_id' => 'id']);
    }

    public function attributeLabels(): array
    {
        return [
            'category_id' => 'Категория',
            'name' => 'Название',
            'description' => 'Описание',
            'price' => 'Цена',
            'duration' => 'Длительность',
            'is_available' => 'Доступность',
        ];
    }
}

