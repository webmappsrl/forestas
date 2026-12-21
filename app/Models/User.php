<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Notifications\Notifiable;
use Wm\WmPackage\Models\Assignment;
use Wm\WmPackage\Models\User as WmUser;

class User extends WmUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Gli enti a cui questo utente è assegnato (oc:9158).
     *
     * Il meccanismo è del package (tabella `assignables`, registro degli ambiti); l'`Ente` è di
     * forestas, quindi la relazione sta qui. È il gemello di `assignedApps()` sul `User` del
     * package.
     */
    public function assignedEntes(): MorphToMany
    {
        return $this->morphedByMany(Ente::class, 'assignable', 'assignables')
            ->using(Assignment::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Gli id degli enti assegnati, per filtrare la lista di Nova.
     *
     * @return list<int>
     */
    public function assignedEnteIds(): array
    {
        return $this->assignedEntes()->pluck('entes.id')->map(fn ($id) => (int) $id)->all();
    }
}
