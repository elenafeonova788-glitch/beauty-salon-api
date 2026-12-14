ШАГ 2. РЕГИСТРАЦИЯ, ВХОД И ПРОФИЛЬ (BEARER-ТОКЕН)
=====================================================

Что добавлено:
- POST /api/register — регистрация клиента;
- POST /api/login — вход и выдача токена на 24 часа;
- GET  /api/profile — просмотр профиля (нужен токен);
- PUT  /api/profile — изменение профиля (нужен токен);
- авторизация по заголовку Authorization: Bearer <token>;
- телефон приводится к единому виду +7XXXXXXXXXX;
- ошибки возвращаются в формате {"error": {"code": "...", "message": "..."}}.

ВАЖНО
В архиве НЕТ config/db.php, чтобы не затереть ваши логин и пароль базы.
При загрузке просто не трогайте этот файл на хостинге.

СОСТАВ АРХИВА
  components/BearerAuth.php
  controllers/ApiController.php
  controllers/UserController.php
  models/BaseActiveRecord.php
  models/User.php
  models/Category.php
  models/Service.php
  models/Master.php
  models/MasterService.php
  models/MasterSchedule.php
  models/Appointment.php
  models/Review.php
  config/web.php

Все модели теперь наследуются от BaseActiveRecord — он автоматически
заполняет created_at и updated_at. Поэтому загружать нужно ВСЕ файлы
из папки models, а не только User.php.

ПОРЯДОК ПРОВЕРКИ (Postman или curl)

1. Регистрация
   POST https://k-feonova.сделай.site/api/register
   Content-Type: application/json

   {"first_name":"Елена","last_name":"Феонова","phone":"+79001234567","password":"Beauty2026"}

   Ожидается 201:
   {"data":{"id":17,"role":"client"}}

   Повторная регистрация с тем же телефоном — 422:
   {"error":{"code":"phone_already_exists","message":"Пользователь с таким номером телефона уже зарегистрирован"}}

2. Вход
   POST https://k-feonova.сделай.site/api/login
   Content-Type: application/json

   {"phone":"+79001234567","password":"Beauty2026"}

   Ожидается 200:
   {"data":{"token":"<token>","expires_in":86400,"role":"client"}}

   Неверный пароль — 401:
   {"error":{"code":"invalid_credentials","message":"Неверный номер телефона или пароль"}}

3. Профиль
   GET https://k-feonova.сделай.site/api/profile
   Authorization: Bearer <token>

   Ожидается 200:
   {"id":17,"first_name":"Елена","last_name":"Феонова","phone":"+79001234567"}

   Без заголовка — 401:
   {"error":{"code":"unauthorized","message":"Для выполнения запроса необходимо авторизоваться"}}

4. Изменение профиля
   PUT https://k-feonova.сделай.site/api/profile
   Authorization: Bearer <token>
   Content-Type: application/json

   {"first_name":"Елена","last_name":"Феонова","phone":"+79001234568"}

   Ожидается 200:
   {"message":"Профиль обновлен"}

   Некорректный телефон — 422:
   {"error":{"code":"validation_error","message":"Ошибка проверки данных","errors":{"phone":["Укажите корректный номер телефона"]}}}

ПРИМЕЧАНИЯ
- Телефон можно вводить в любом виде: 8 900 123-45-67, +7 (900) 123-45-67,
  9001234567. В базу он сохраняется как +79001234567.
- Токен живёт 24 часа (86400 секунд), после этого нужно войти заново.
- Если ранее загружали api/diag.php — удалите его с хостинга.

СЛЕДУЮЩИЙ ШАГ
Каталог услуг: GET /api/categories, GET /api/services с фильтрами,
POST /api/categories и POST /api/services для администратора.
