<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            // The controller sets the 'conversation' relation, so an anonymous
            // donation requester's messages show the stand-in sender.
            'sender' => $this->whenLoaded('sender', fn () => $this->relationLoaded('conversation')
                && $this->sender_id === $this->conversation->seller_id
                && $this->conversation->hidesSellerFrom($request->user() ?? auth('sanctum')->user())
                    ? UserResource::anonymous()
                    : new UserResource($this->sender)),
            'body' => $this->body,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
