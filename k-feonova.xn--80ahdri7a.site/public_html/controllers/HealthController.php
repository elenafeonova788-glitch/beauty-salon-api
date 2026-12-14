<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\web\Controller;

/**
 * Служебная проверка работоспособности API и подключения к базе данных.
 * Маршрут: GET /api/health
 */
class HealthController extends Controller
{
    public function actionIndex(): array
    {
        try {
            $db = Yii::$app->db;
            $db->open();

            return [
                'status' => 'ok',
                'app' => Yii::$app->name,
                'database' => $db->createCommand('SELECT DATABASE()')->queryScalar(),
                'tables' => $db->createCommand('SHOW TABLES')->queryColumn(),
            ];
        } catch (\Throwable $e) {
            Yii::$app->response->statusCode = 500;

            // Внутренние подробности не отдаём клиенту: они пишутся в runtime/logs.
            Yii::error($e->getMessage(), __METHOD__);

            return [
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'Не удалось подключиться к базе данных',
                ],
            ];
        }
    }
}

