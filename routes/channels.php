<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('scholar-exports.{userId}.{exportId}', function ($user, $userId, $exportId) {
    return (int) $user->id === (int) $userId;
});
