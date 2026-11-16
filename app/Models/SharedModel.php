<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

abstract class SharedModel extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::saving(function (): never {
            throw new LogicException('Shared domain data is read-only in the owner portal.');
        });
        static::deleting(function (): never {
            throw new LogicException('Shared domain data is read-only in the owner portal.');
        });
    }
}
