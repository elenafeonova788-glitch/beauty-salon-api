<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\User;
use Yii;
use yii\web\Controller;

/**
 * Базовый контроллер API.
 *
 * Содержит помощники для единообразного формирования ошибок
 * и проверки прав доступа.
 */
abstract class ApiController extends Controller
{
    /**
     * Ошибка в формате {"error": {"code": "...", "message": "..."}}.
     */
    protected function errorResponse(int $statusCode, string $code, string $message, array $extra = []): array
    {
        Yii::$app->response->statusCode = $statusCode;

        return [
            'error' => array_merge(
                [
                    'code' => $code,
                    'message' => $message,
                ],
                $extra
            ),
        ];
    }

    /**
     * Ошибка проверки данных:
     * {"error": {"code": "validation_error", "message": "...", "errors": {...}}}
     */
    protected function validationErrorResponse(array $errors): array
    {
        return $this->errorResponse(
            422,
            'validation_error',
            'Ошибка проверки данных',
            ['errors' => $errors]
        );
    }

    /**
     * Текущий пользователь (гарантированно есть после BearerAuth).
     */
    protected function currentUser(): User
    {
        /** @var User $user */
        $user = Yii::$app->user->identity;

        return $user;
    }

    /**
     * Проверяет, что текущий пользователь — администратор.
     * Возвращает готовый ответ с ошибкой 403 либо null, если проверка пройдена.
     */
    protected function requireAdmin(string $forbiddenMessage): array|null
    {
        $user = Yii::$app->user->identity;

        if ($user === null || $user->role !== User::ROLE_ADMIN) {
            return $this->errorResponse(403, 'forbidden', $forbiddenMessage);
        }

        return null;
    }
}

