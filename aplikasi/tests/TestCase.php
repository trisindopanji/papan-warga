<?php

namespace Tests;

use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        if (! $app->environment('testing') || $app['config']->get('database.default') !== 'sqlite' || $app['config']->get('database.connections.sqlite.database') !== ':memory:' || $app['config']->get('database.connections.sqlite.url')) {
            throw new \RuntimeException('Tes menolak database selain SQLite in-memory atau lingkungan selain testing.');
        }

        return $app;
    }

    // Fixture authentication simulates the session established by staff login.
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);
        if ($user instanceof User && in_array($user->role, StaffAccess::ROLES, true)) {
            $this->withSession(['staff_user_id' => (int) $user->id, 'staff_access_version' => (int) $user->staff_access_version]);
        }

        return $this;
    }
}
