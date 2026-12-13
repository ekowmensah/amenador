<?php
namespace Modules\Pharmacy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosDirections
{
    public function save($sale, array $input): void
    {
        $products = $input['products'] ?? [];
        $withDirections = array_filter($products, fn ($product) => is_array($product) && array_key_exists('pharmacy_direction', $product));
        if (!$withDirections) return;
        abort_unless(auth()->user()->can('pharmacy.view') && auth()->user()->can('pharmacy.dispense'), 403);
        $business = (int) session('user.business_id');
        abort_unless($business && $business === (int) $sale->business_id && $business === (int) auth()->user()->business_id, 403);
        $locations = auth()->user()->permitted_locations();
        abort_unless($locations === 'all' || in_array((string) $sale->location_id, array_map('strval', $locations), true), 403);
        foreach ($withDirections as $product) {
            if (!is_string($product['pharmacy_direction']) || mb_strlen($product['pharmacy_direction']) > 2000)
                throw ValidationException::withMessages(['pharmacy_direction' => 'Directions must be text of at most 2,000 characters.']);
        }
        $lines = DB::table('transaction_sell_lines')->where('transaction_id', $sale->id)->orderBy('id')->get();
        $existing = [];
        foreach ($products as $product) if (!empty($product['transaction_sell_lines_id'])) $existing[] = (int) $product['transaction_sell_lines_id'];
        $used = [];
        foreach ($products as $product) {
            if (!is_array($product)) continue;
            $line = null;
            if (!empty($product['transaction_sell_lines_id'])) {
                $line = $lines->first(fn ($item) => (int) $item->id === (int) $product['transaction_sell_lines_id']);
            } else {
                $line = $lines->first(function ($item) use ($product, $used, $existing) {
                    return !in_array((int) $item->id, $used, true) && !in_array((int) $item->id, $existing, true)
                        && (int) $item->product_id === (int) ($product['product_id'] ?? 0)
                        && (int) $item->variation_id === (int) ($product['variation_id'] ?? 0)
                        && empty($item->parent_sell_line_id);
                });
            }
            if ($line) $used[] = (int) $line->id;
            if (!array_key_exists('pharmacy_direction', $product)) continue;
            if (!$line) throw ValidationException::withMessages(['pharmacy_direction' => 'Could not match the directions to the sale item.']);
            $text = trim($product['pharmacy_direction']);
            $record = DB::table('pharmacy_records')->where('business_id', $business)->where('transaction_id', $sale->id)->first();
            if (!$record && $text === '') continue;
            if (!$record) {
                DB::table('pharmacy_records')->insertOrIgnore(['business_id' => $business, 'location_id' => $sale->location_id,
                    'transaction_id' => $sale->id, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                $record = DB::table('pharmacy_records')->where('business_id', $business)->where('transaction_id', $sale->id)->first();
            }
            $old = DB::table('pharmacy_directions')->where('record_id', $record->id)->where('sell_line_id', $line->id)->first();
            $value = $text === '' ? null : $text;
            if ((!$old && $value === null) || ($old && $old->patient_instruction === $value)) continue;
            $values = ['patient_instruction' => $value, 'confirmed_by' => null, 'confirmed_at' => null, 'confirmation_hash' => null,
                'updated_by' => auth()->id(), 'updated_at' => now()];
            if (!$old) $values['created_at'] = now();
            DB::table('pharmacy_directions')->updateOrInsert(['record_id' => $record->id, 'sell_line_id' => $line->id], $values);
            $saved = DB::table('pharmacy_directions')->where('record_id', $record->id)->where('sell_line_id', $line->id)->first();
            DB::table('pharmacy_direction_history')->insert(['record_id' => $record->id, 'sell_line_id' => $line->id,
                'snapshot' => json_encode($saved), 'actor_id' => auth()->id(), 'action' => 'changed', 'created_at' => now()]);
        }
    }
}
