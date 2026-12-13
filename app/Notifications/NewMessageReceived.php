<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class NewMessageReceived extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(private readonly Message $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        // An anonymous donation requester stays anonymous here too: no id,
        // no name (sender_anonymous lets each surface render it in its language).
        $anonymous = $this->message->conversation->hidesSellerFrom($notifiable)
            && $this->message->sender_id === $this->message->conversation->seller_id;
        $name = $anonymous ? 'صاحب الطلب' : $this->message->sender->name;

        return [
            'type' => 'new_message',
            'conversation_id' => $this->message->conversation_id,
            'sender_id' => $anonymous ? null : $this->message->sender_id,
            'sender_name' => $name,
            'sender_anonymous' => $anonymous,
            'body' => $this->message->body,
            'message' => "رسالة جديدة من {$name}",
        ];
    }
}
