<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\User;
use Yii;
use yii\db\IntegrityException;

/**
 * Регистрация, вход и профиль пользователя.
 *
 * Маршруты:
 *   POST /api/register
 *   POST /api/login
 *   GET  /api/profile
 *   PUT  /api/profile
 */
class UserController extends ApiController
{
    public function behaviors(): array
    {
        return [
            'authenticator' => [
                'class' => BearerAuth::class,
                'only' => ['profile', 'update-profile'],
            ],
        ];
    }

    /**
     * POST /api/register
     */
    public function actionRegister(): array
    {
        $request = Yii::$app->request;

        $user = new User();
        $user->scenario = User::SCENARIO_REGISTER;
        $user->first_name = trim((string) $request->post('first_name', ''));
        $lastName = trim((string) $request->post('last_name', ''));
        $user->last_name = $lastName === '' ? null : $lastName;
        $user->phone = (string) $request->post('phone', '');
        $user->password = (string) $request->post('password', '');
        $user->role = User::ROLE_CLIENT;

        if (!$user->validate()) {
            return $this->validationErrorResponse($user->getErrors());
        }

        if (User::findByPhone($user->phone) !== null) {
            return $this->phoneAlreadyExists();
        }

        $user->password_hash = Yii::$app->security->generatePasswordHash((string) $user->password);
        $user->password = null;

        try {
            if (!$user->save(false)) {
                return $this->errorResponse(500, 'internal_error', 'Не удалось сохранить пользователя');
            }
        } catch (IntegrityException $e) {
            // Гонка запросов: телефон успели зарегистрировать параллельно.
            return $this->phoneAlreadyExists();
        }

        Yii::$app->response->statusCode = 201;

        return [
            'data' => [
                'id' => (int) $user->id,
                'role' => $user->role,
            ],
        ];
    }

    /**
     * POST /api/login
     */
    public function actionLogin(): array
    {
        $request = Yii::$app->request;

        $phone = (string) $request->post('phone', '');
        $password = (string) $request->post('password', '');

        $user = User::findByPhone($phone);

        if (
            $user === null
            || !Yii::$app->security->validatePassword($password, $user->password_hash)
        ) {
            return $this->errorResponse(401, 'invalid_credentials', 'Неверный номер телефона или пароль');
        }

        $token = $user->generateAccessToken();

        return [
            'data' => [
                'token' => $token,
                'expires_in' => User::TOKEN_TTL,
                'role' => $user->role,
            ],
        ];
    }

    /**
     * GET /api/profile
     */
    public function actionProfile(): array
    {
        return $this->currentUser()->toProfileArray();
    }

    /**
     * PUT /api/profile
     */
    public function actionUpdateProfile(): array
    {
        $request = Yii::$app->request;
        $user = $this->currentUser();

        $firstName = $request->post('first_name');
        if ($firstName !== null) {
            $user->first_name = trim((string) $firstName);
        }

        $lastName = $request->post('last_name');
        if ($lastName !== null) {
            $lastName = trim((string) $lastName);
            $user->last_name = $lastName === '' ? null : $lastName;
        }

        $phone = $request->post('phone');
        if ($phone !== null) {
            $user->phone = (string) $phone;
        }

        if (!$user->validate()) {
            return $this->validationErrorResponse($user->getErrors());
        }

        $existing = User::findByPhone($user->phone);
        if ($existing !== null && (int) $existing->id !== (int) $user->id) {
            return $this->phoneAlreadyExists();
        }

        try {
            $user->save(false);
        } catch (IntegrityException $e) {
            return $this->phoneAlreadyExists();
        }

        return ['message' => 'Профиль обновлен'];
    }

    private function phoneAlreadyExists(): array
    {
        return $this->errorResponse(
            422,
            'phone_already_exists',
            'Пользователь с таким номером телефона уже зарегистрирован'
        );
    }
}

