<?php

use App\Models\InteractiveGameSession;
use App\Models\Lobby;
use App\Models\User;
use App\Support\SpaceAccess;
use Illuminate\Support\Facades\Broadcast;

/*
| Canaux privés du temps réel (voir App\Realtime\Realtime). Les droits reprennent ceux des endpoints
| JSON que le navigateur relit à chaque signal.
*/

Broadcast::channel('user.{id}', fn (User $user, int $id): bool => (int) $user->id === $id);

Broadcast::channel('lobby.{id}', function (User $user, int $id): bool {
    $spaceId = Lobby::query()->whereKey($id)->value('space_id');

    return $spaceId !== null && SpaceAccess::checkSpaceAccess((int) $spaceId, (int) $user->id) !== null;
});

Broadcast::channel('play.{id}', function (User $user, int $id): bool {
    $spaceId = InteractiveGameSession::query()->whereKey($id)->value('space_id');

    return $spaceId !== null && SpaceAccess::checkSpaceAccess((int) $spaceId, (int) $user->id) !== null;
});
