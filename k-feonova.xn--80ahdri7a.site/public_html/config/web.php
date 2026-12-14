<?php

declare(strict_types=1);

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'beauty-salon-api',
    'name' => 'REST API «Салон красоты»',
    'language' => 'ru-RU',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                'class' => \yii\symfonymailer\Mailer::class,
                // send all mails to a file by default.
                'useFileTransport' => true,
                'viewPath' => '@app/mail',
            ],
        ],
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm' => '@vendor/npm-asset',
    ],
    'components' => [
        'request' => [
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => 'beauty-salon-api-2026-cookie-validation-key',
            // REST API работает без сессий и CSRF-токенов
            'enableCsrfValidation' => false,
            'parsers' => [
                'application/json' => \yii\web\JsonParser::class,
            ],
        ],
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
        'user' => [
            'identityClass' => \app\models\User::class,
            // для REST API сессии не используются, авторизация идёт по Bearer-токену
            'enableSession' => false,
            'enableAutoLogin' => false,
        ],
        'errorHandler' => [
            'errorAction' => null,
        ],
        'mailer' => \yii\mail\MailerInterface::class,
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        // Ошибки формируем в едином формате {"error": {"code": ..., "message": ...}}
        'response' => [
            'class' => \yii\web\Response::class,
            'format' => \yii\web\Response::FORMAT_JSON,
            'charset' => 'UTF-8',
            'on beforeSend' => static function ($event): void {
                $response = $event->sender;
                if ($response->statusCode < 400 || !is_array($response->data)) {
                    return;
                }

                $data = $response->data;
                // Если контроллер уже вернул ошибку в нашем формате — не трогаем.
                if (isset($data['error'])) {
                    return;
                }

                $status = $response->statusCode;

                // Коды ошибок по ТЗ — строковые.
                $codes = [
                    400 => 'bad_request',
                    401 => 'unauthorized',
                    403 => 'forbidden',
                    404 => 'not_found',
                    405 => 'method_not_allowed',
                    409 => 'conflict',
                    422 => 'validation_error',
                    429 => 'too_many_requests',
                ];
                $code = $codes[$status] ?? ($status >= 500 ? 'internal_error' : 'request_error');

                $message = $data['message'] ?? 'Ошибка запроса';

                if ($status === 404) {
                    $message = 'Страница не найдена';
                } elseif ($status >= 500 && !YII_DEBUG) {
                    $message = 'Внутренняя ошибка сервера';
                }

                $response->data = [
                    'error' => [
                        'code' => $code,
                        'message' => $message,
                    ],
                ];
            },
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'enableStrictParsing' => true,
            'showScriptName' => false,
            'rules' => [
                // Служебная проверка API и подключения к БД
                'GET health' => 'health/index',

                // Регистрация и вход
                'POST register' => 'user/register',
                'POST login' => 'user/login',

                // Профиль клиента
                'GET profile' => 'user/profile',
                'PUT profile' => 'user/update-profile',

                // Каталог услуг
                'GET categories' => 'category/index',
                'POST categories' => 'category/create',
                'GET services' => 'service/index',
                'GET services/<id:\d+>' => 'service/view',
                'POST services' => 'service/create',

                // Мастера и расписание
                'GET masters' => 'master/index',
                'GET masters/<id:\d+>/schedule' => 'master/schedule',
                'PUT masters/<id:\d+>/schedule' => 'master/update-schedule',

                // Записи на услуги
                'GET appointments' => 'appointment/index',
                'POST appointments' => 'appointment/create',
                'PUT appointments/<id:\d+>' => 'appointment/update',

                // Отзывы
                'GET reviews' => 'review/index',
                'POST reviews' => 'review/create',
                'PUT reviews/<id:\d+>' => 'review/update',
            ],
        ],
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => \yii\debug\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        'allowedIPs' => ['127.0.0.1', '::1', '*'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => \yii\gii\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        'allowedIPs' => ['127.0.0.1', '::1', '*'],
    ];
}

return $config;

