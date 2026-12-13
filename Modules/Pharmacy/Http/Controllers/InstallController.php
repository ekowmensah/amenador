<?php
namespace Modules\Pharmacy\Http\Controllers;
use Illuminate\Routing\Controller;

class InstallController extends Controller
{
    private function authorizeInstall() { abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('manage_modules'), 403); }
    public function index() { $this->authorizeInstall(); return view('pharmacy::install'); }
    public function install()
    {
        $this->authorizeInstall();
        try { app(\Modules\Pharmacy\Services\Installer::class)->install(); }
        catch (\Throwable $e) { report($e); return back()->withErrors(['install' => 'Installation failed. Check the application log and database permissions.']); }
        return redirect()->action([\App\Http\Controllers\Install\ModulesController::class, 'index'])->with('status', ['success' => 1, 'msg' => 'Pharmacy installed. Assign Pharmacy permissions to the appropriate roles.']);
    }
    public function update() { return $this->index(); }
    public function uninstall() { $this->authorizeInstall(); return view('pharmacy::uninstall'); }
    public function runUninstall()
    {
        $this->authorizeInstall();
        try { \Module::findOrFail('Pharmacy')->disable(); \App\System::where('key', 'pharmacy_version')->delete(); }
        catch (\Throwable $e) { report($e); return back()->withErrors(['uninstall' => 'Could not disable Pharmacy.']); }
        app('files')->delete(app()->getCachedRoutesPath());
        return redirect()->action([\App\Http\Controllers\Install\ModulesController::class, 'index'])->with('status', ['success' => 1, 'msg' => 'Pharmacy disabled; records and private files retained.']);
    }
}
