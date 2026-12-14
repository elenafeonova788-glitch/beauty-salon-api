<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;
use yii\web\IdentityInterface;

/**
 * Пользователь системы (клиент или администратор).
 *
 * @property int $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $phone
 * @property string|null $email
 * @property string $password_hash
 * @property string $role
 * @property string|null $access_token_hash
 * @property string|null $token_expires_at
 * @property string $created_at
 * @property string $updated_at
 */
class User extends BaseActiveRecord implements IdentityInterface
{
    public const ROLE_CLIENT = 'client';
    public const ROLE_ADMIN = 'admin';

    /** Срок жизни токена доступа — 24 часа (86400 секунд), как в ТЗ. */
    public const TOKEN_TTL = 86400;

    public const SCENARIO_REGISTER = 'register';

    /**
     * Пароль в открытом виде. Не хранится в базе: используется только при
     * регистрации и входе, затем превращается в password_hash.
     */
    public string|null $password = null;

    public static function tableName(): string
    {
        return 'users';
    }

    public function rules(): array
    {
        return [
            [['first_name'], 'required', 'message' => 'Укажите имя'],
            [['first_name'], 'string', 'max' => 100, 'tooLong' => 'Имя не должно превышать 100 символов'],
            [['last_name'], 'string', 'max' => 100, 'tooLong' => 'Фамилия не должна превышать 100 символов'],
            [['phone'], 'validatePhone'],
            [
                ['password'],
                'required',
                'on' => self::SCENARIO_REGISTER,
                'message' => 'Укажите пароль',
            ],
            [
                ['password'],
                'string',
                'min' => 8,
                'max' => 72,
                'on' => self::SCENARIO_REGISTER,
                'tooShort' => 'Пароль должен содержать не менее 8 символов',
                'tooLong' => 'Пароль не должен превышать 72 символа',
            ],
            [['role'], 'in', 'range' => [self::ROLE_CLIENT, self::ROLE_ADMIN]],
            [['access_token_hash'], 'string', 'length' => 64],
            [['token_expires_at'], 'safe'],
            [['password_hash'], 'string', 'max' => 255],
        ];
    }

    /**
     * Приводит телефон к единому виду +7XXXXXXXXXX.
     * Возвращает null, если номер некорректный.
     */
    public static function normalizePhone(string|null $phone): string|null
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === null || $digits === '') {
            return null;
        }

        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7' . substr($digits, 1);
        } elseif (strlen($digits) === 10) {
            $digits = '7' . $digits;
        }

        if (strlen($digits) !== 11 || $digits[0] !== '7') {
            return null;
        }

        return '+' . $digits;
    }

    /**
     * Ищет пользователя по телефону. Сравнение идёт по последним 10 цифрам,
     * потому что в старых записях номера хранятся в разном формате
     * (8911..., +7922..., 911...).
     */
    public static function findByPhone(string|null $phone): static|null
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        $last10 = substr($digits, -10);

        return static::find()
            ->where(
                "RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 10) = :phone",
                [':phone' => $last10]
            )
            ->one();
    }

    /**
     * Валидатор телефона: проверяет формат и сразу сохраняет номер
     * в нормализованном виде ( +7XXXXXXXXXX ).
     */
    public function validatePhone(string $attribute, array|null $params = null): void
    {
        $normalized = self::normalizePhone($this->$attribute);

        if ($normalized === null) {
            $this->addError($attribute, 'Укажите корректный номер телефона');

            return;
        }

        $this->$attribute = $normalized;
    }

    /**
     * Выдаёт новый токен доступа. В базе хранится только SHA-256 хеш.
     * Возвращает сам токен — его нужно передать клиенту.
     */
    public function generateAccessToken(): string
    {
        $token = bin2hex(random_bytes(32));

        $this->access_token_hash = hash('sha256', $token);
        $this->token_expires_at = gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL);

        $this->updateAttributes(['access_token_hash', 'token_expires_at']);

        return $token;
    }

    /**
     * Данные профиля для ответа API (без служебных полей).
     */
    public function toProfileArray(): array
    {
        return [
            'id' => (int) $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'phone' => $this->phone,
        ];
    }

    /**
     * Не отдаём в API служебные поля.
     */
    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['password_hash'], $fields['access_token_hash'], $fields['token_expires_at']);

        return $fields;
    }

    public function getAppointments(): ActiveQuery
    {
        return $this->hasMany(Appointment::class, ['user_id' => 'id']);
    }

    public function getReviews(): ActiveQuery
    {
        return $this->hasMany(Review::class, ['user_id' => 'id']);
    }

    public static function findIdentity($id): static|null
    {
        return static::findOne((int) $id);
    }

    public static function findIdentityByAccessToken($token, $type = null): static|null
    {
        if (!is_string($token) || $token === '') {
            return null;
        }

        return static::find()
            ->where(['access_token_hash' => hash('sha256', $token)])
            ->andWhere(['>', 'token_expires_at', gmdate('Y-m-d H:i:s')])
            ->one();
    }

    public function getId(): int|string
    {
        return $this->id;
    }

    public function getAuthKey(): string|null
    {
        return null;
    }

    public function validateAuthKey($authKey): bool
    {
        return false;
    }
}

