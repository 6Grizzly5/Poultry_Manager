<?php
namespace App\Support;

/** Hiérarchie des rôles d'une exploitation : agent < manager < admin. */
final class Roles
{
    public const RANK = ['agent' => 1, 'manager' => 2, 'admin' => 3];

    public static function allows(?string $have, string $need): bool
    {
        return (self::RANK[$have] ?? 0) >= (self::RANK[$need] ?? 99);
    }
}
