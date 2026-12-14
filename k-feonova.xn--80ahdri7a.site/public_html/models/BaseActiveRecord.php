<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Базовая модель: автоматически заполняет created_at и updated_at.
 *
 * Это нужно, чтобы INSERT не зависел от настроек сервера MySQL/MariaDB
 * (explicit_defaults_for_timestamp) и не отправлял NULL в NOT NULL-колонки.
 */
abstract class BaseActiveRecord extends ActiveRecord
{
    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        if ($this->hasAttribute('created_at') && $insert && empty($this->created_at)) {
            $this->created_at = $now;
        }

        if ($this->hasAttribute('updated_at') && empty($this->updated_at)) {
            $this->updated_at = $now;
        }

        return true;
    }
}
