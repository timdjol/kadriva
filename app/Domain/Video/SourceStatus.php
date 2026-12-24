<?php

namespace App\Domain\Video;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SourceStatus: string implements HasColor, HasLabel
{
    case Ok = 'ok';
    case Restricted = 'restricted';
    case Broken = 'broken';
    case Error = 'error';

    public static function fromHttp(int $code): self
    {
        return match (true) {
            $code >= 200 && $code < 300 => self::Ok,
            in_array($code, [401, 403, 451], true) => self::Restricted,
            $code === 429 || $code >= 500 => self::Error,
            default => self::Broken,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Ok => 'Доступна',
            self::Restricted => 'Доступ ограничен',
            self::Broken => 'Не работает',
            self::Error => 'Не удалось проверить',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Restricted, self::Error => 'warning',
            self::Broken => 'danger',
        };
    }
}
