<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A café guest with a promo account. Authenticates on the `customer` guard,
 * which is completely separate from staff users — customers cannot reach any
 * staff page (those routes use the default `web` guard).
 */
class Customer extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function claims()
    {
        return $this->hasMany(PromoClaim::class);
    }

    public function stamps()
    {
        return $this->hasMany(PromoStamp::class);
    }
}
