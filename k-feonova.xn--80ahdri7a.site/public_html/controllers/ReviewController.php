<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\Appointment;
use app\models\Review;
use app\models\User;
use Yii;
use yii\db\IntegrityException;

/**
 * Отзывы клиентов и их модерация.
 *
 * Маршруты:
 *   GET  /api/reviews       — опубликованные отзывы и рейтинг (гость, клиент);
 *                             администратор видит все отзывы;
 *   POST /api/reviews       — создание отзыва по выполненной записи (клиент);
 *   PUT  /api/reviews/{id}  — модерация отзыва (администратор).
 */
class ReviewController extends ApiController
{
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function behaviors(): array
    {
        return [
            'authenticator' => [
                'class' => BearerAuth::class,
                'only' => ['create', 'update'],
            ],
        ];
    }

    /**
     * GET /api/reviews?master_id=&page=&per_page=
     */
    public function actionIndex(): array
    {
        $request = Yii::$app->request;

        $pageParam = $request->get('page');
        $page = $pageParam === null ? 1 : $this->positiveIntOrNull($pageParam);
        if ($page === null) {
            return $this->errorResponse(400, 'invalid_parameter', 'Параметр page должен быть положительным числом');
        }

        $perPageParam = $request->get('per_page');
        $perPage = $perPageParam === null ? self::DEFAULT_PER_PAGE : $this->positiveIntOrNull($perPageParam);
        if ($perPage === null) {
            return $this->errorResponse(400, 'invalid_parameter', 'Параметр per_page должен быть положительным числом');
        }
        $perPage = min($perPage, self::MAX_PER_PAGE);

        $masterId = null;
        $masterParam = $request->get('master_id');
        if ($masterParam !== null && $masterParam !== '') {
            $masterId = $this->positiveIntOrNull($masterParam);
            if ($masterId === null) {
                return $this->errorResponse(400, 'invalid_parameter', 'Параметр master_id должен быть положительным числом');
            }
        }

        $user = $this->optionalUser();
        $isAdmin = $user !== null && $user->role === User::ROLE_ADMIN;

        $query = Review::find()->alias('r')->select(['r.*']);

        if ($masterId !== null) {
            $query
                ->innerJoin('appointments a', 'a.id = r.appointment_id')
                ->andWhere(['a.master_id' => $masterId]);
        }

        if (!$isAdmin) {
            $query->andWhere(['r.status' => Review::STATUS_PUBLISHED]);
        }

        $count = (int) (clone $query)->count();

        $reviews = $query
            ->orderBy(['r.created_at' => SORT_DESC, 'r.id' => SORT_DESC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->all();

        $items = [];
        foreach ($reviews as $review) {
            $items[] = $this->formatReview($review);
        }

        // Рейтинг считается только по опубликованным отзывам.
        $ratingQuery = Review::find()
            ->alias('r')
            ->andWhere(['r.status' => Review::STATUS_PUBLISHED]);

        if ($masterId !== null) {
            $ratingQuery
                ->innerJoin('appointments a', 'a.id = r.appointment_id')
                ->andWhere(['a.master_id' => $masterId]);
        }

        $average = $ratingQuery->average('r.rating');

        return [
            'count' => $count,
            'page' => $page,
            'per_page' => $perPage,
            'rating' => $average === null ? null : round((float) $average, 2),
            'items' => $items,
        ];
    }

    /**
     * POST /api/reviews
     *
     * Тело: appointment_id, rating, text.
     */
    public function actionCreate(): array
    {
        $request = Yii::$app->request;
        $user = $this->currentUser();

        $errors = [];

        $appointment = null;
        $appointmentId = $this->positiveIntOrNull($request->post('appointment_id'));
        if ($appointmentId === null) {
            $errors['appointment_id'][] = 'Укажите запись';
        } else {
            $appointment = Appointment::findOne($appointmentId);

            if ($appointment === null) {
                $errors['appointment_id'][] = 'Запись не найдена';
            } elseif ((int) $appointment->user_id !== (int) $user->id) {
                return $this->errorResponse(403, 'forbidden', 'Нельзя оставить отзыв по чужой записи');
            }
        }

        $rating = null;
        $rawRating = $request->post('rating');
        if (!is_scalar($rawRating) || trim((string) $rawRating) === '') {
            $errors['rating'][] = 'Укажите оценку';
        } elseif (preg_match('/^[1-5]$/', trim((string) $rawRating)) !== 1) {
            $errors['rating'][] = 'Оценка должна быть от 1 до 5';
        } else {
            $rating = (int) $rawRating;
        }

        $text = null;
        $rawText = $request->post('text');
        if (!is_scalar($rawText) || trim((string) $rawText) === '') {
            $errors['text'][] = 'Напишите текст отзыва';
        } else {
            $text = trim((string) $rawText);
            if (mb_strlen($text) > 500) {
                $errors['text'][] = 'Текст отзыва не должен превышать 500 символов';
            }
        }

        if ($errors !== []) {
            return $this->validationErrorResponse($errors);
        }

        /** @var Appointment $appointment */

        if ($appointment->status !== Appointment::STATUS_COMPLETED) {
            return $this->errorResponse(
                409,
                'review_conflict',
                'Отзыв уже создан или запись еще не выполнена'
            );
        }

        if (Review::find()->where(['appointment_id' => $appointment->id])->exists()) {
            return $this->errorResponse(
                409,
                'review_conflict',
                'Отзыв уже создан или запись еще не выполнена'
            );
        }

        $review = new Review();
        $review->user_id = (int) $user->id;
        $review->appointment_id = (int) $appointment->id;
        $review->rating = (int) $rating;
        $review->text = (string) $text;
        $review->status = Review::STATUS_PENDING;

        if (!$review->validate()) {
            return $this->validationErrorResponse($review->getErrors());
        }

        try {
            if (!$review->save(false)) {
                return $this->errorResponse(500, 'internal_error', 'Не удалось сохранить отзыв');
            }
        } catch (IntegrityException $e) {
            return $this->errorResponse(
                409,
                'review_conflict',
                'Отзыв уже создан или запись еще не выполнена'
            );
        }

        Yii::$app->response->statusCode = 201;

        return [
            'data' => [
                'id' => (int) $review->id,
                'status' => $review->status,
            ],
        ];
    }

    /**
     * PUT /api/reviews/{id}
     *
     * Тело: status (published или rejected).
     */
    public function actionUpdate(int $id): array
    {
        $forbidden = $this->requireAdmin('Модерировать отзывы может только администратор');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $review = Review::findOne($id);
        if ($review === null) {
            return $this->errorResponse(404, 'review_not_found', 'Отзыв не найден');
        }

        $status = Yii::$app->request->post('status');
        $allowed = [Review::STATUS_PUBLISHED, Review::STATUS_REJECTED];

        if (!is_string($status) || !in_array($status, $allowed, true)) {
            return $this->validationErrorResponse([
                'status' => ['Допустимые значения: published или rejected'],
            ]);
        }

        $review->status = $status;

        if (!$review->save(false)) {
            return $this->errorResponse(500, 'internal_error', 'Не удалось изменить статус отзыва');
        }

        return [
            'data' => [
                'id' => (int) $review->id,
                'status' => $review->status,
            ],
        ];
    }

    private function formatReview(Review $review): array
    {
        return [
            'id' => (int) $review->id,
            'user_id' => (int) $review->user_id,
            'appointment_id' => (int) $review->appointment_id,
            'rating' => (int) $review->rating,
            'text' => $review->text,
            'status' => $review->status,
            'created_at' => str_replace(' ', 'T', (string) $review->created_at),
        ];
    }

    /**
     * Пользователь по заголовку Authorization, но без обязательной авторизации.
     * Нужен для GET: гость и клиент видят только опубликованные отзывы,
     * администратор — все.
     */
    private function optionalUser(): User|null
    {
        $header = Yii::$app->request->headers->get('Authorization');

        if (!is_string($header) || preg_match('/^Bearer\s+(\S+)$/i', $header, $matches) !== 1) {
            return null;
        }

        $user = User::findIdentityByAccessToken($matches[1]);

        return $user instanceof User ? $user : null;
    }

    private function positiveIntOrNull(mixed $value): int|null
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $number = (int) $value;

            return $number > 0 ? $number : null;
        }

        return null;
    }
}
