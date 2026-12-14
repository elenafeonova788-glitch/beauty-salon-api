<?php

declare(strict_types=1);

namespace app\components;

use yii\filters\auth\HttpBearerAuth;
use yii\web\UnauthorizedHttpException;

/**
 * Авторизация по Bearer-токену с ответом в формате API.
 */
class BearerAuth extends HttpBearerAuth
{
    /**
     * Если токен не передан или просрочен — отдаём 401 с понятным текстом.
     * Код ошибки "unauthorized" подставляется в config/web.php.
     */
    public function handleFailure($response): void
    {
        throw new UnauthorizedHttpException('Для выполнения запроса необходимо авторизоваться');
    }
}
