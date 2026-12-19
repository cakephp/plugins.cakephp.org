<?php
declare(strict_types=1);

namespace App\Model\Enum;

use Cake\Database\Type\EnumLabelInterface;
use Cake\Database\Type\EnumLabelTrait;

/**
 * The combined outcome of every check run and commit status on a branch head.
 */
enum CiStatus: string implements EnumLabelInterface
{
    use EnumLabelTrait;

    case Passing = 'passing';
    case Failing = 'failing';
    case Pending = 'pending';
    case Unknown = 'unknown';

    /**
     * Badge modifier used by admin listings.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Passing => 'badge-success',
            self::Failing => 'badge-error',
            self::Pending => 'badge-warning',
            self::Unknown => 'badge-neutral',
        };
    }
}
