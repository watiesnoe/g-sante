<?php

namespace App\Validation;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Le compte choisi doit pouvoir consulter (recette du 17/12/2026) : une secrétaire ou un
 * laborantin pouvait être choisi comme médecin d'un ticket, d'un rendez-vous, ou comme
 * chirurgien. Le contrôle porte sur la permission et non sur le nom du rôle, pour que les
 * rôles personnalisés (« pédiatre », « chirurgien »…) restent acceptés.
 * À placer après « existe:users,id ».
 */
class PeutConsulter implements ValidationRule
{
    /** @param string[] $permissions il suffit d'en avoir une */
    public function __construct(private array $permissions, private string $message)
    {
    }

    public static function medecin(): self
    {
        return new self(['consultations.create'], 'Le compte choisi n\'est pas un médecin (il ne peut pas consulter).');
    }

    /** Consultation au ticket : médecin, ou sage-femme pour les consultations de maternité */
    public static function consultant(): self
    {
        return new self(['consultations.create', 'maternity.create'], 'Le compte choisi n\'est ni médecin ni sage-femme.');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = User::find($value);
        $autorise = $user && collect($this->permissions)->contains(fn($p) => $user->can($p));
        if (!$autorise) {
            $fail($this->message);
        }
    }
}
