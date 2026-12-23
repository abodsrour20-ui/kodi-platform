<?php

namespace App\Policies;

use App\Models\LessonMedia;
use App\Models\User;

class LessonMediaPolicy
{
    public function view(User $user, LessonMedia $media): bool
    {
        $lesson = $media->lesson;

        if (! $lesson || $lesson->trashed()) {
            return $user->isAdmin() && $lesson !== null;
        }

        return app(LessonPolicy::class)->view($user, $lesson);
    }
}
