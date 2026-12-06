<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'cashier' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'role' => $this->user->role]),
            'total_amount' => number_format((float) $this->total_amount, 2, '.', ''),
            'status' => $this->status,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
            ])),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
