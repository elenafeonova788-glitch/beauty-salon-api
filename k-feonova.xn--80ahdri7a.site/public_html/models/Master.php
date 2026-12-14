<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;

/**
 * Мастер салона.
 *
 * @property int $id
 * @property string $name
 * @property string $specialization
 * @property string|null $phone
 * @property bool|int $is_active
 * @property string $created_at
 * @property string $updated_at
 */
class Master extends BaseActiveRecord
{
    public static function tableName(): string
    {
        return 'masters';
    }

    public function rules(): array
    {
        return [
            [['name', 'specialization'], 'required'],
            [['name', 'specialization'], 'string', 'max' => 100],
            [['phone'], 'string', 'max' => 20],
            [['phone'], 'match', 'pattern' => '/^\+?\d{10,15}$/', 'skipOnEmpty' => true],
            [['is_active'], 'boolean'],
        ];
    }

    public function getMasterServices(): ActiveQuery
    {
        return $this->hasMany(MasterService::class, ['master_id' => 'id']);
    }

    public function getServices(): ActiveQuery
    {
        return $this->hasMany(Service::class, ['id' => 'service_id'])->via('masterServices');
    }

    public function getSchedules(): ActiveQuery
    {
        return $this->hasMany(MasterSchedule::class, ['master_id' => 'id']);
    }

    public function getAppointments(): ActiveQuery
    {
        return $this->hasMany(Appointment::class, ['master_id' => 'id']);
    }
}

