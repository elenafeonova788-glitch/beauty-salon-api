<?php

declare(strict_types=1);

namespace app\controllers;

use app\components\BearerAuth;
use app\models\Category;
use Yii;
use yii\db\IntegrityException;

/**
 * Категории услуг.
 *
 * Маршруты:
 *   GET  /api/categories — список категорий (гость, клиент);
 *   POST /api/categories — добавление категории (администратор).
 */
class CategoryController extends ApiController
{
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
     * GET /api/categories
     */
    public function actionIndex(): array
    {
        $items = [];

        foreach (Category::find()->orderBy(['name' => SORT_ASC])->all() as $category) {
            $items[] = $this->formatCategory($category);
        }

        return ['items' => $items];
    }

    /**
     * POST /api/categories
     */
    public function actionCreate(): array
    {
        $forbidden = $this->requireAdmin('Недостаточно прав для добавления категории');
        if ($forbidden !== null) {
            return $forbidden;
        }

        $request = Yii::$app->request;

        $category = new Category();
        $category->name = trim((string) $request->post('name', ''));

        $description = $request->post('description');
        $description = $description === null ? null : trim((string) $description);
        $category->description = $description === '' ? null : $description;

        if (!$category->validate()) {
            return $this->validationErrorResponse($category->getErrors());
        }

        try {
            if (!$category->save(false)) {
                return $this->errorResponse(500, 'internal_error', 'Не удалось сохранить категорию');
            }
        } catch (IntegrityException $e) {
            return $this->validationErrorResponse([
                'name' => ['Категория с таким названием уже существует'],
            ]);
        }

        Yii::$app->response->statusCode = 201;

        return [
            'data' => [
                'id' => (int) $category->id,
                'name' => $category->name,
            ],
        ];
    }

    private function formatCategory(Category $category): array
    {
        return [
            'id' => (int) $category->id,
            'name' => $category->name,
            'description' => $category->description,
        ];
    }
}
