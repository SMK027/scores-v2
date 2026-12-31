<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Signal « l'état a changé » envoyé sur un canal privé (notifications d'un compte, lobby, partie en
 * ligne) ou public (écran géant d'une compétition). Il ne transporte pas l'état : le navigateur relit l'endpoint JSON existant, qui reste seul
 * juge des droits et du format. Diffusé immédiatement (pas de worker de file d'attente).
 */
class LiveChannelChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    public function __construct(public readonly string $channel, public readonly string $reason = 'changed')
    {
    }

    public function broadcastOn(): Channel
    {
        // Écran géant : page publique sans compte, le canal est nommé par le jeton secret du lien.
        return str_starts_with($this->channel, 'screen.') ? new Channel($this->channel) : new PrivateChannel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'changed';
    }

    /**
     * @return array{reason: string}
     */
    public function broadcastWith(): array
    {
        return ['reason' => $this->reason];
    }
}
