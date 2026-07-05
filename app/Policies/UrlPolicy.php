<?php

namespace App\Policies;

use App\Models\Url;
use App\Models\User;

class UrlPolicy
{
    /**
     * A user may only act on links they own. Reused by the dashboard (#9),
     * QR codes (#12), analytics (#13), and the API (#15).
     */
    public function view(User $user, Url $url): bool
    {
        return $this->owns($user, $url);
    }

    public function update(User $user, Url $url): bool
    {
        return $this->owns($user, $url);
    }

    public function delete(User $user, Url $url): bool
    {
        return $this->owns($user, $url);
    }

    public function toggle(User $user, Url $url): bool
    {
        return $this->owns($user, $url);
    }

    private function owns(User $user, Url $url): bool
    {
        return $url->user_id === $user->id;
    }
}
