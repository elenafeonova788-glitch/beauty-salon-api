<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\Service;
use Yii;
use yii\db\IntegrityException;

/**
 * Услуги салона.
 *
 * Маршруты:
 *   GET  /api/services        — список услуг с фильтрами и постраничной выдачей;
 *   GET  /api/services/{id}   — одна услуга;
 *   POST /api/services        — добавление услуги (администратор).
 */
class ServiceController extends ApiController
{
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function behaviors(): array
    {
        return [
            'authenticator' => [
                'class' => BearerAuth::class,
                'only' => ['create'],
            ],
        ];
    }

    /**
     * GET /api/services?category_id=&search=&price_min=&price_max=&page=&per_page=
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

        $categoryParam = $request->get('category_id');
        $categoryId = null;
        if ($categoryParam !== null && $categoryParam !== '') {
            $categoryId = $this->positiveIntOrNull($categoryParam);
            if ($categoryId === null) {
                return $this->errorResponse(400, 'invalid_parameter', 'Параметр category_id должен быть положительным числом');
            }
        }

        $priceMin = null;
        $priceMax = null;

        $priceMinParam = $request->get('price_min');
        if ($priceMinParam !== null && $priceMinParam !== '') {
            if (!is_numeric($priceMinParam)) {
                return $this->errorResponse(400, 'invalid_parameter', 'Параметр price_min должен быть числом');
            }
            $priceMin = (float) $priceMinParam;
        }

        $priceMaxParam = $request->get('price_max');
        if ($priceMaxParam !== null && $priceMaxParam !== '') {
            if (!is_numeric($priceMaxParam)) {
                return $this->errorResponse(400, 'invalid_parameter', 'Параметр price_max должен быть числом');
            }
            $priceMax = (float) $priceMaxParam;
        }

        if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
            return $this->errorResponse(400, 'invalid_parameter', 'Параметр price_min не может быть больше price_max');
        }

        $search = trim((string) $request->get('search', ''));
        if (mb_strlen($search) > 100) {
            $search = mb_substr($search, 0, 100);
        }

        $query = Service::find();

        if ($categoryId !== null) {
            $query->andWhere(['category_id' => $categoryId]);
        }
        if ($search !== '') {
            $query->andWhere(['like', 'name', $search]);
        }
        if ($priceMin !== null) {
            $query->andWhere(['>=', 'price', $priceMin]);
        }
        if ($priceMax !== null) {
            $query->andWhere(['<=', 'price', $priceMax]);
        }

        $count = (int) (clone $query)->count();

        $services = $query
            ->orderBy(['id' => SORT_ASC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->all();

        $items = [];
        foreach ($services as $service) {
            $items[] = $this->formatService($service);
        }

        return [
            'count' => $count,
            'page' => $page,
            'per_page' => $perPage,
            'items' => $items,
        ];
    }

    /**
     * GET /api/services/{id}
     */
    public function actionView(int $id): array
    {
        $service = Service::findOne($id);

        if ($service === null) {
            return $this->errorResponse(404, 'service_not_found', 'Услуга не найдена');
        }

        return $this->formatService($service);
    }

    /**
     * POST /api/services
     */
    public function actionCreate(): array
    {
        $forbidden = $this->requireAdmin('Недостаточно прав для добавления услуги');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $request = Yii::$app->request;

        $service = new Service();
        $service->name = trim((string) $request->post('name', ''));
        $service->category_id = (int) $request->post('category_id', 0);
        $service->price = $request->post('price');
        $service->duration = $request->post('duration');

        $description = $request->post('description');
        $description = $description === null ? null : trim((string) $description);
        $service->description = $description === '' ? null : $description;

        $available = $request->post('is_available');
        if ($available === null) {
            $service->is_available = true;
        } else {
            $parsed = filter_var($available, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $service->is_available = $parsed === null ? true : $parsed;
        }

        if (!$service->validate()) {
            return $this->validationErrorResponse($service->getErrors());
        }

        try {
            if (!$service->save(false)) {
                return $this->errorResponse(500, 'internal_error', 'Не удалось сохранить услугу');
            }
        } catch (IntegrityException $e) {
            return $this->validationErrorResponse([
                'name' => ['Услуга с таким названием уже есть в выбранной категории'],
            ]);
        }

        Yii::$app->response->statusCode = 201;

        return [
            'data' => [
                'id' => (int) $service->id,
                'name' => $service->name,
            ],
        ];
    }

    private function formatService(Service $service): array
    {
        return [
            'id' => (int) $service->id,
            'category_id' => (int) $service->category_id,
            'name' => $service->name,
            'description' => $service->description,
            'price' => $this->formatPrice($service->price),
            'duration' => (int) $service->duration,
            'is_available' => (bool) $service->is_available,
        ];
    }

    /**
     * Цена в JSON: 2500 вместо "2500.00", но 2499.99 остаётся дробной.
     */
    private function formatPrice(string|int|float $price): int|float
    {
        $value = (float) $price;

        return floor($value) === $value ? (int) $value : round($value, 2);
    }

    /**
     * Возвращает положительное целое число или null, если значение некорректно.
     */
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
