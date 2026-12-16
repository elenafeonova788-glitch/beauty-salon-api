<?php

declare(strict_types=1);

return [
    'class' => \yii\db\Connection::class,
    'dsn' => 'mysql:host=localhost;dbname=feonova_beauty_salon;charset=utf8mb4',
  
    'username' => 'feonova_beauty_salon',
    'password' => 'coco$2007F',
    'charset' => 'utf8mb4',

    // Кеширование схемы БД ускоряет работу API.
    'enableSchemaCache' => true,
    'schemaCacheDuration' => 3600,
    'schemaCache' => 'cache',
];

