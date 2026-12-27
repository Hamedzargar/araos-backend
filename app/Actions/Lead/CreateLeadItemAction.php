<?php

namespace App\Actions\Lead;

use App\Models\Lead;
use App\Models\LeadItem;
use App\Support\BundleMaterialExplosion;
use App\Support\BundleSelectionResolver;
use Illuminate\Support\Facades\DB;

class CreateLeadItemAction
{
    public function execute(Lead $lead, array $data): LeadItem
    {
        return DB::transaction(function () use ($lead, $data) {
            $type = $data['type'];

            $item = LeadItem::create([
                'lead_id' => $lead->id,
                'type' => $type,
                'product_id' => $type === 'product' ? ($data['product_id'] ?? null) : null,
                'bundle_id' => $type === 'bundle' ? ($data['bundle_id'] ?? null) : null,
                'custom_name' => $type === 'custom_product' ? ($data['custom_name'] ?? null) : null,
                'custom_photo_media_id' => $type === 'custom_product' ? ($data['custom_photo_media_id'] ?? null) : null,
                'quantity' => $data['quantity'] ?? 1,
                'status' => 'draft',
            ]);

            if ($type === 'bundle' && $item->bundle_id) {
                // sady: اعمال کالای جایگزین انتخاب‌شده در اجزای محصول
                $resolver = BundleSelectionResolver::fromArray($data['selections'] ?? []);
                $explosion = (new BundleMaterialExplosion)->explode(
                    $item->bundle,
                    $resolver,
                    (int) $item->quantity,
                );

                foreach ($explosion as $row) {
                    $item->components()->create([
                        'product_id' => $row['product_id'],
                        'quantity' => $row['quantity'],
                        'status' => 'pending_price',
                    ]);
                }
            }

            return $item->fresh(['components.product', 'product', 'bundle', 'customPhoto']);
        });
    }
}
