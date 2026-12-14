<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ScholarExportProgressUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public int $userId,
        public string $exportId,
        public int $percent,
        public string $label,
        public string $status = 'processing', // 'processing' | 'ready' | 'failed'
        public ?string $downloadUrl = null, 
        public ?string $errorMessage = null,
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("scholar-exports.{$this->userId}.{$this->exportId}"),
        ];
    }

    public function broadcastAs(): string {
        return 'export.progress';
    }

    public function broadcastWith(){
        return [
            'percent'  => $this->percent,
            'label'  => $this->label,
            'status'  => $this->status,
            'download_url'  => $this->downloadUrl,
            'error'  => $this->errorMessage,
        ];
    }
}
