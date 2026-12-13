<?php
namespace Modules\Pharmacy\Http\Controllers;

use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;

class DispensingController extends Controller
{
    private function business(Request $request): int
    {
        abort_unless($request->user()->can('pharmacy.view'), 403);
        $business = (int) $request->session()->get('user.business_id');
        abort_unless($business && $business === (int) $request->user()->business_id, 403);
        abort_unless(Schema::hasTable('pharmacy_records'), 503, 'Install the Pharmacy module first.');
        return $business;
    }
    private function sales(Request $request)
    {
        $business = $this->business($request);
        $locations = $request->user()->permitted_locations();
        return Transaction::where('business_id', $business)->where('type', 'sell')
            ->when($locations !== 'all', function ($q) use ($locations) { $q->whereIn('location_id', $locations); });
    }
    private function sale(Request $request, $id)
    {
        return $this->sales($request)->with(['contact', 'location', 'sell_lines.product', 'sell_lines.lot_details'])->findOrFail($id);
    }
    private function record($sale, $user)
    {
        DB::table('pharmacy_records')->insertOrIgnore(['business_id' => $sale->business_id, 'location_id' => $sale->location_id,
            'transaction_id' => $sale->id, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('pharmacy_records')->where('business_id', $sale->business_id)->where('transaction_id', $sale->id)->first();
    }
    private function confirmationHash($sale, $record, $line): string
    {
        return hash('sha256', json_encode([$sale->id, $sale->contact_id, $sale->location_id, $line->id, $line->product_id,
            $line->variation_id, $line->product->name ?? null, $line->sub_unit_id, (string) $line->quantity, $line->lot_no_line_id,
            $record->patient_name, $record->prescriber, $record->prescription_date]));
    }
    public function index(Request $request)
    {
        $query = $this->sales($request)->with(['contact', 'location']);
        $search = trim((string) $request->input('q', ''));
        if ($search !== '') $query->where('invoice_no', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%');
        $sales = $query->orderByDesc('id')->paginate(30)->appends(['q' => $search]);
        return response()->view('pharmacy::index', compact('sales', 'search'))->header('Cache-Control', 'private, no-store');
    }
    public function show(Request $request, $id)
    {
        $sale = $this->sale($request, $id);
        $record = DB::table('pharmacy_records')->where('business_id', $sale->business_id)->where('transaction_id', $sale->id)->first();
        $directions = $record ? DB::table('pharmacy_directions')->where('record_id', $record->id)->get()->keyBy('sell_line_id') : collect();
        $currentConfirmations = [];
        foreach ($sale->sell_lines as $line) {
            $direction = $directions->get($line->id);
            $currentConfirmations[$line->id] = $record && $direction && $direction->confirmed_at && $direction->confirmation_hash && hash_equals($direction->confirmation_hash, $this->confirmationHash($sale, $record, $line));
        }
        $attachments = $record ? DB::table('pharmacy_attachments')->where('record_id', $record->id)->orderByDesc('id')->get() : collect();
        $history = $record ? DB::table('pharmacy_direction_history as h')->leftJoin('users as u', 'u.id', '=', 'h.actor_id')
            ->where('h.record_id', $record->id)->select('h.*', 'u.first_name', 'u.last_name')->orderByDesc('h.id')->limit(25)->get() : collect();
        return response()->view('pharmacy::sale', compact('sale', 'record', 'directions', 'attachments', 'history', 'currentConfirmations'))->header('Cache-Control', 'private, no-store');
    }
    public function save(Request $request, $id)
    {
        $sale = $this->sale($request, $id);
        abort_unless($request->user()->can('pharmacy.dispense'), 403);
        $data = $request->validate([
            'patient_name' => 'nullable|string|max:191', 'prescriber' => 'nullable|string|max:191', 'prescription_date' => 'nullable|date_format:Y-m-d',
            'lines' => 'nullable|array', 'lines.*' => 'array:dose,route,frequency,duration,patient_instruction,confirm',
            'lines.*.dose' => 'nullable|string|max:80', 'lines.*.route' => 'nullable|string|max:80',
            'lines.*.frequency' => 'nullable|string|max:191', 'lines.*.duration' => 'nullable|string|max:80',
            'lines.*.patient_instruction' => 'nullable|string|max:2000', 'lines.*.confirm' => 'nullable|boolean',
        ]);
        $lineIds = $sale->sell_lines->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach (array_keys($data['lines'] ?? []) as $lineId) abort_unless(in_array((string) $lineId, $lineIds, true), 422);
        foreach ($data['lines'] ?? [] as $line) if (!empty($line['confirm'])) abort_unless($request->user()->can('pharmacy.confirm'), 403);
        DB::transaction(function () use ($request, $sale, $data) {
            DB::table('transactions')->where('id', $sale->id)->lockForUpdate()->first();
            $record = $this->record($sale, $request->user());
            $recordChanged = ($record->patient_name ?: null) !== ($data['patient_name'] ?? null) || ($record->prescriber ?: null) !== ($data['prescriber'] ?? null) || ($record->prescription_date ?: null) !== ($data['prescription_date'] ?? null);
            DB::table('pharmacy_records')->where('id', $record->id)->update(['patient_name' => $data['patient_name'] ?? null,
                'prescriber' => $data['prescriber'] ?? null, 'prescription_date' => $data['prescription_date'] ?? null, 'updated_at' => now()]);
            if ($recordChanged) DB::table('pharmacy_direction_history')->insert(['record_id' => $record->id, 'sell_line_id' => 0,
                'snapshot' => json_encode(['patient_name' => $data['patient_name'] ?? null, 'prescriber' => $data['prescriber'] ?? null, 'prescription_date' => $data['prescription_date'] ?? null]), 'actor_id' => $request->user()->id, 'action' => 'patient updated', 'created_at' => now()]);
            $record = DB::table('pharmacy_records')->where('id', $record->id)->first();
            foreach ($data['lines'] ?? [] as $lineId => $input) {
                $values = [];
                foreach (['dose', 'route', 'frequency', 'duration', 'patient_instruction'] as $key) {
                    $value = trim((string) ($input[$key] ?? ''));
                    $values[$key] = $value === '' ? null : $value;
                }
                $old = DB::table('pharmacy_directions')->where('record_id', $record->id)->where('sell_line_id', $lineId)->first();
                $changed = !$old;
                if ($old) foreach ($values as $key => $value) if (($old->$key ?: null) !== $value) $changed = true;
                if (!$old && !array_filter($values)) continue;
                if (!empty($input['confirm'])) {
                    if (empty($values['patient_instruction'])) throw \Illuminate\Validation\ValidationException::withMessages(['lines' => 'Enter the patient-facing directions before confirming.']);
                    $values['confirmed_by'] = $request->user()->id; $values['confirmed_at'] = now();
                    $values['confirmation_hash'] = $this->confirmationHash($sale, $record, $sale->sell_lines->firstWhere('id', (int) $lineId));
                } elseif ($changed) { $values['confirmed_by'] = null; $values['confirmed_at'] = null; $values['confirmation_hash'] = null; }
                if (!$changed && empty($input['confirm'])) continue;
                $values['updated_by'] = $request->user()->id; $values['updated_at'] = now();
                if (!$old) $values['created_at'] = now();
                DB::table('pharmacy_directions')->updateOrInsert(['record_id' => $record->id, 'sell_line_id' => $lineId], $values);
                $saved = DB::table('pharmacy_directions')->where('record_id', $record->id)->where('sell_line_id', $lineId)->first();
                DB::table('pharmacy_direction_history')->insert(['record_id' => $record->id, 'sell_line_id' => $lineId,
                    'snapshot' => json_encode($saved), 'actor_id' => $request->user()->id, 'action' => !empty($input['confirm']) ? 'confirmed' : 'changed', 'created_at' => now()]);
            }
        });
        return redirect()->route('pharmacy.sale', $sale->id)->with('status', ['success' => 1, 'msg' => 'Dispensing information saved.']);
    }
    public function upload(Request $request, $id)
    {
        $sale = $this->sale($request, $id);
        abort_unless($request->user()->can('pharmacy.attach'), 403);
        $request->validate(['prescription' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240']);
        $file = $request->file('prescription');
        $path = $file->store('prescriptions/'.$sale->business_id, 'pharmacy_private');
        if (!$path) throw new \RuntimeException('Could not store prescription.');
        try {
            DB::transaction(function () use ($request, $sale, $file, $path) {
                $record = $this->record($sale, $request->user());
                DB::table('pharmacy_attachments')->insert(['record_id' => $record->id, 'path' => $path,
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 191),
                    'mime' => $file->getMimeType(), 'uploaded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('pharmacy_direction_history')->insert(['record_id' => $record->id, 'sell_line_id' => 0,
                    'snapshot' => json_encode(['file' => basename(str_replace('\\', '/', $file->getClientOriginalName()))]), 'actor_id' => $request->user()->id, 'action' => 'uploaded', 'created_at' => now()]);
            });
        } catch (\Throwable $e) { Storage::disk('pharmacy_private')->delete($path); throw $e; }
        return redirect()->route('pharmacy.sale', $sale->id)->with('status', ['success' => 1, 'msg' => 'Prescription uploaded.']);
    }
    public function attachment(Request $request, $id, $attachment)
    {
        $sale = $this->sale($request, $id);
        $record = DB::table('pharmacy_records')->where('business_id', $sale->business_id)->where('transaction_id', $sale->id)->first();
        abort_unless($record, 404);
        $file = DB::table('pharmacy_attachments')->where('record_id', $record->id)->where('id', $attachment)->first();
        abort_unless($file && Storage::disk('pharmacy_private')->exists($file->path), 404);
        return Storage::disk('pharmacy_private')->download($file->path, $file->original_name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
    public function label(Request $request, $id, $line)
    {
        $sale = $this->sale($request, $id);
        abort_unless($request->user()->can('pharmacy.confirm'), 403);
        $item = $sale->sell_lines->firstWhere('id', (int) $line); abort_unless($item, 404);
        abort_unless($sale->status === 'final', 409, 'Save the sale as final before printing a dispensing label.');
        $record = DB::table('pharmacy_records')->where('business_id', $sale->business_id)->where('transaction_id', $sale->id)->first();
        abort_unless($record, 404);
        $direction = DB::table('pharmacy_directions')->where('record_id', $record->id)->where('sell_line_id', $item->id)->whereNotNull('confirmed_at')->first();
        abort_unless($direction, 403, 'Directions must be confirmed before printing.');
        abort_unless($direction->confirmation_hash && hash_equals($direction->confirmation_hash, $this->confirmationHash($sale, $record, $item)), 409, 'The sale or patient details changed. Review and confirm the directions again.');
        return response()->view('pharmacy::label', compact('sale', 'record', 'item', 'direction'))->header('Cache-Control', 'private, no-store');
    }
    public function products(Request $request)
    {
        $business = $this->business($request); abort_unless($request->user()->can('pharmacy.products'), 403);
        $q = trim((string) $request->input('q', ''));
        $products = DB::table('products as p')->leftJoin('pharmacy_products as pp', function ($join) use ($business) {
            $join->on('pp.product_id', '=', 'p.id')->where('pp.business_id', '=', $business);
        })->where('p.business_id', $business)->when($q !== '', fn ($query) => $query->where('p.name', 'like', '%'.$q.'%'))
            ->select('p.id', 'p.name', 'p.sku', 'pp.is_medicine', 'pp.prescription_required', 'pp.strength', 'pp.dosage_form')->orderBy('p.name')->paginate(25)->appends(['q' => $q]);
        return view('pharmacy::products', compact('products', 'q'));
    }
    public function saveProduct(Request $request, $product)
    {
        $business = $this->business($request); abort_unless($request->user()->can('pharmacy.products'), 403);
        abort_unless(DB::table('products')->where('business_id', $business)->where('id', $product)->exists(), 404);
        $data = $request->validate(['is_medicine' => 'nullable|boolean', 'prescription_required' => 'nullable|boolean', 'strength' => 'nullable|string|max:100', 'dosage_form' => 'nullable|string|max:100']);
        DB::table('pharmacy_products')->updateOrInsert(['business_id' => $business, 'product_id' => $product], [
            'is_medicine' => !empty($data['is_medicine']), 'prescription_required' => !empty($data['prescription_required']),
            'strength' => $data['strength'] ?? null, 'dosage_form' => $data['dosage_form'] ?? null, 'updated_at' => now()]);
        return back()->with('status', ['success' => 1, 'msg' => 'Product information saved.']);
    }
}
