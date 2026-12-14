<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Категория услуг салона.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string $created_at
 * @property string $updated_at
 */
class Category extends BaseActiveRecord
{
    public static function tableName(): string
    {
        return 'categories';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required', 'message' => 'Укажите название категории'],
            [['name'], 'string', 'max' => 100],
            [['name'], 'unique', 'message' => 'Категория с таким названием уже существует'],
            [['description'], 'string', 'max' => 500],
        ];
    }

    public function getServices(): ActiveQuery
    {
        return $this->hasMany(Service::class, ['category_id' => 'id']);
    }

    public function attributeLabels(): array
    {
        return [
            'name' => 'Название',
            'description' => 'Описание',
        ];
    }
}

