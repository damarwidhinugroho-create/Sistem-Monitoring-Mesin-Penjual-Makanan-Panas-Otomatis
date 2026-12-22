<?php

namespace App\Auth;

use App\Models\Operator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Hash;

class DemoOperatorProvider implements UserProvider
{
    private const DEMO_PASSWORD = 'budi123';

    public function retrieveById($identifier): ?Authenticatable
    {
        return match ($identifier) {
            '1' => $this->demoOperator(),
            '2' => $this->simulationOperator(),
            default => null,
        };
    }

    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        $operator = $this->retrieveById($identifier);

        return $operator !== null && hash_equals((string) $operator->getRememberToken(), (string) $token)
            ? $operator
            : null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void
    {
        $user->setRememberToken($token);
    }

    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        return match (mb_strtolower(trim((string) ($credentials['username'] ?? '')))) {
            'budi' => $this->demoOperator(),
            'simulasiorder' => $this->simulationOperator(),
            default => null,
        };
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        if (! isset($credentials['password'])) {
            return false;
        }

        return $user->getAttribute('role') === 'simulation'
            ? Hash::check((string) $credentials['password'], (string) $user->getAuthPassword())
            : hash_equals(self::DEMO_PASSWORD, (string) $credentials['password']);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // The demo password belongs to the provider and is not persisted.
    }

    private function demoOperator(): Operator
    {
        $operator = new Operator();
        $operator->setRawAttributes([
            'id' => '1',
            'name' => 'Budi',
            'username' => 'Budi',
            'password' => self::DEMO_PASSWORD,
            'role' => 'admin',
        ]);

        return $operator;
    }

    private function simulationOperator(): Operator
    {
        $operator = new Operator();
        $operator->setRawAttributes([
            'id' => '2',
            'name' => 'Simulasi Order',
            'username' => 'simulasiorder',
            'password' => Hash::make('password'),
            'role' => 'simulation',
        ]);

        return $operator;
    }
}
