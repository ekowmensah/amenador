<?php

namespace Modules\Storefront\Services;

use App\Transaction;
use Illuminate\Validation\ValidationException;

class OrderWorkflow
{
    public function canConfirm(int $businessId): bool
    {
        return auth()->check() && (auth()->user()->can('superadmin') || auth()->user()->hasRole('Admin#'.$businessId)
            || auth()->user()->can('direct_sell.access') || auth()->user()->can('sell.create'));
    }

    public function creating(Transaction $sale): void
    {
        if ($sale->sales_order_ids && Transaction::where('business_id', $sale->business_id)->where('source', 'storefront')
            ->where('type', 'sales_order')->whereIn('id', $sale->sales_order_ids)->exists()) {
            throw ValidationException::withMessages(['order' => 'Confirm this order from Storefront orders to keep its payment and tracking linked.']);
        }
    }

    public function updating(Transaction $sale): void
    {
        if ($sale->source !== 'storefront' || $sale->type !== 'sales_order') { return; }
        if (($sale->isDirty('status') && $sale->status !== 'ordered')
            || ($sale->isDirty('shipping_status') && ! in_array($sale->shipping_status, ['ordered', 'cancelled'], true))) {
            throw ValidationException::withMessages(['order' => 'Confirm the storefront sales order before preparing or delivering it.']);
        }
    }

    public function updatingOrder(\Modules\Storefront\Entities\StoreOrder $order): void
    {
        if ($order->isDirty('fulfilment_status') && $order->requiresConfirmation()
            && ! in_array($order->fulfilment_status, ['received', 'cancelled'], true)) {
            throw ValidationException::withMessages(['order' => 'Confirm the sales order before changing preparation progress.']);
        }
    }

    public function deleting(Transaction $sale): void
    {
        // Older hosts ran stock restoration for sales orders even though no stock was deducted.
        // Their delete controller rolls back when this guard throws, preventing inflated stock.
        if ($sale->source === 'storefront' && $sale->type === 'sales_order' && $sale->status === 'draft'
            && $sale->getRawOriginal('status') !== 'draft') {
            throw ValidationException::withMessages(['order' => 'Cancel this unconfirmed order from Storefront on this host.']);
        }
    }
}
