<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Связь «мастер — услуга».
 *
 * @property int $master_id
 * @property int $service_id
 */
class MasterService extends BaseActiveRecord
{
    public static function tableName(): string
    {
        return 'master_services';
    }

    public function rules(): array
    {
        return [
            [['master_id', 'service_id'], 'required'],
            [['master_id', 'service_id'], 'integer'],
            [['master_id'], 'exist', 'targetClass' => Master::class, 'targetAttribute' => 'id'],
            [['service_id'], 'exist', 'targetClass' => Service::class, 'targetAttribute' => 'id'],
            [
                ['master_id', 'service_id'],
                'unique',
                'targetAttribute' => ['master_id', 'service_id'],
                'comboNotUnique' => 'Эта услуга уже закреплена за мастером',
            ],
        ];
    }

    public function getMaster(): ActiveQuery
    {
        return $this->hasOne(Master::class, ['id' => 'master_id']);
    }

    public function getService(): ActiveQuery
    {
        return $this->hasOne(Service::class, ['id' => 'service_id']);
    }
}

