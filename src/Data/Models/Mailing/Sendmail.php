<?php

namespace Rivet\Data\Models\Mailing;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Rivet\Data\Models\BaseModel;
use Rivet\Mail\BaseMail;
use Symfony\Component\Mime\Address;

/**
 * An email, either already sent (logged by the mail listeners) or waiting to
 * be sent by SendmailService ('sent_at' null).
 *
 * The content of a waiting email is [ 'template' => ..., 'attributes' => [] ].
 */
class Sendmail extends BaseModel
{
    use HasFactory, SoftDeletes;

    private const JSON_PREFIX = '__json:';

    public $log_uid = 'Sendmail';

    protected $fillable = [
        'token', 'from', 'to', 'subject', 'content', 'sent_at', 'is_success',
    ];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'is_success' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $mail) => $mail->token ??= self::tokenize());
    }

    /**
     * Written as an address or a list of one, read as [ 'address', 'name' ].
     */
    protected function from(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => self::decodeAddresses($value)[0],
            set: fn (string|array $value) => self::encodeAddresses(
                is_array($value) && is_assoc_array($value) ? [$value] : $value
            ),
        );
    }

    /**
     * Written and read as a list of addresses.
     */
    protected function to(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => self::decodeAddresses($value),
            set: fn (string|array $value) => self::encodeAddresses($value),
        );
    }

    protected function content(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => Str::startsWith($value, self::JSON_PREFIX)
                ? self::restoreContent(json_decode(Str::after($value, self::JSON_PREFIX), true))
                : $value,
            set: fn (string|array $value) => is_array($value)
                ? self::JSON_PREFIX.json_encode(self::neutralizeContent($value))
                : e($value),
        );
    }

    /**
     * Send a waiting email.
     *
     * @return bool False if its content is not [ 'template', 'attributes' ]
     */
    public function send(): bool
    {
        $content = $this->content;

        if (! is_array($content) || ! isset($content['template'], $content['attributes'])) {
            return false;
        }

        Mail::send(new BaseMail($content['template'], [
            ...$content['attributes'],
            'subject' => $this->subject,
            'from_address' => $this->from['address'],
            'from_name' => $this->from['name'],
            'to_addresses' => array_map(
                fn (array $to) => ['email' => $to['address'], 'name' => $to['name']], $this->to
            ),
            // Lets the mail listeners update this row instead of adding one.
            'sendmail_token' => $this->token,
        ]));

        return $this->update(['sent_at' => now()]);
    }

    public static function tokenize(): string
    {
        do {
            $token = Str::random(32);
        } while (self::where('token', $token)->exists());

        return $token;
    }

    /**
     * Replace the models by 'Class:id' so the content can be stored. Other
     * objects are dropped.
     */
    private static function neutralizeContent(array $content): array
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = self::neutralizeContent($value);
            } elseif (is_object($value)) {
                if (isset($value->id)) {
                    $content[$key] = $value::class.":{$value->id}";
                } else {
                    unset($content[$key]);
                }
            }
        }

        return $content;
    }

    private static function restoreContent(array $content): array
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = self::restoreContent($value);
            } elseif (is_string($value) && preg_match('/^([\w\\\\]+):(\w+)$/', $value, $match)
                && is_subclass_of($match[1], Model::class)
            ) {
                $content[$key] = $match[1]::find($match[2]);
            }
        }

        return $content;
    }

    /**
     * Stored as 'Name: address, Name: address'.
     */
    private static function encodeAddresses(string|array $addresses): string
    {
        if (is_string($addresses)) {
            return $addresses;
        }

        return implode(', ', array_map(function (array|Address $address) {
            [$name, $email] = $address instanceof Address
                ? [$address->getName(), $address->getAddress()]
                : [$address['name'], $address['address'] ?? $address['email']];

            return "{$name}: {$email}";
        }, $addresses));
    }

    private static function decodeAddresses(string $addresses): array
    {
        return array_map(fn (string $address) => [
            'address' => Str::after($address, ': '),
            'name' => Str::before($address, ': '),
        ], explode(', ', $addresses));
    }
}
