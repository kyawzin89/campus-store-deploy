<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'name' => $this->name,
            'price' => (float) $this->price,
            'stock_quantity' => (int) $this->stock_quantity,
            'is_low_stock' => $this->stock_quantity <= 5,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
