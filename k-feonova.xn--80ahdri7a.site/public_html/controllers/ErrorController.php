<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\web\Controller;
use yii\web\HttpException;

/**
 * Возвращает ошибки API в едином JSON-формате.
 *
 * Сейчас основной формат ошибок задаётся в config/web.php через
 * событие response::beforeSend. Этот контроллер оставлен как резервный
 * вариант и не используется, пока в настройках errorHandler.errorAction = null.
 */
class ErrorController extends Controller
{
    public function actionIndex($exception = null): array
    {
        $statusCode = $exception instanceof HttpException ? $exception->statusCode : 500;

        if ($exception instanceof HttpException) {
            $message = $exception->getMessage();
        } elseif (YII_DEBUG && $exception !== null) {
            $message = $exception->getMessage();
        } else {
            $message = 'Внутренняя ошибка сервера';
        }

        Yii::$app->response->statusCode = $statusCode;

        $error = [
            'code' => $statusCode,
            'message' => $message,
        ];

        if (YII_DEBUG && $exception !== null && !($exception instanceof HttpException)) {
            $error['debug'] = [
                'type' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        }

        return ['error' => $error];
    }
}
