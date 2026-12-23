<?php

use Illuminate\Support\Facades\Broadcast;

// قناة حضور للمستخدم وحده: تتيح إنهاء اتصالات Reverb عند إبطال الجلسة.
Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id ? ['id' => $user->id] : false);
