<?php

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Support\StaffNotifier;
use App\Support\WebPush;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fase 6: llaves VAPID de las notificaciones push (se generan una sola vez).
Artisan::command('webpush:keys', function () {
    [$public, $private] = WebPush::newKeyPair();
    $this->line('Copia estas dos líneas a tu .env (la privada no se comparte con nadie):');
    $this->line('VAPID_PUBLIC_KEY='.WebPush::base64url($public));
    $this->line('VAPID_PRIVATE_KEY='.WebPush::base64url($private));
})->purpose('Genera las llaves VAPID de las notificaciones push de la APP del cliente');

// Fase 6 (CU-09): recordatorio un día antes de la cita. Lo corre `php artisan schedule:work` cada hora.
Artisan::command('citas:recordatorios', function () {
    $due = Appointment::with(['customer.business', 'customer.pushSubscriptions', 'service:id,name'])
        ->whereIn('status', ['pendiente', 'confirmada'])
        ->whereNull('reminder_sent_at')
        ->whereBetween('starts_at', [now(), now()->addDay()])
        ->get()
        // Las que se apartaron con menos de un día de anticipación no necesitan recordatorio.
        ->filter(fn (Appointment $appointment) => $appointment->created_at->lte($appointment->starts_at->copy()->subDay()));

    foreach ($due as $appointment) {
        $appointment->notifyCustomer("Recordatorio: tu cita de {$appointment->service->name} es {$appointment->whenText()}.");
        $appointment->update(['reminder_sent_at' => now()]);
    }

    $this->info("Recordatorios enviados: {$due->count()}.");
})->purpose('Manda el recordatorio de las citas de mañana al celular de cada cliente');

Schedule::command('citas:recordatorios')->hourly();

// Fase 8: al empleado, una hora antes de su cita (si nadie la tiene asignada, al dueño).
Artisan::command('citas:avisos-personal', function () {
    $due = Appointment::with(['customer:id,name', 'service:id,name'])
        ->whereIn('status', ['pendiente', 'confirmada'])
        ->whereNull('staff_reminder_sent_at')
        ->whereBetween('starts_at', [now(), now()->addHour()])
        ->get()
        // Las que se apartaron con menos de una hora de anticipación no necesitan recordatorio.
        ->filter(fn (Appointment $appointment) => $appointment->created_at->lte($appointment->starts_at->copy()->subHour()));

    foreach ($due as $appointment) {
        StaffNotifier::send(
            $appointment->business_id,
            'Cita a las '.$appointment->starts_at->format('H:i'),
            "{$appointment->customer->name} · {$appointment->service->name}",
            '/agenda',
            [$appointment->user_id],
            admins: ! $appointment->user_id,
        );
        $appointment->update(['staff_reminder_sent_at' => now()]);
    }

    $this->info("Recordatorios al personal: {$due->count()}.");
})->purpose('Avisa al empleado de cada cita una hora antes (al dueño, si nadie la tiene asignada)');

Schedule::command('citas:avisos-personal')->everyFiveMinutes();

// Fase 8: hasta tres días antes de que venza, la membresía al cliente y la mensualidad de Lapicera al dueño.
Artisan::command('avisos:vencimientos', function () {
    $day = fn (Carbon $date) => match (true) {
        $date->isToday() => 'hoy',
        $date->isTomorrow() => 'mañana',
        default => 'el '.$date->copy()->locale('es')->isoFormat('dddd D [de] MMMM'),
    };

    $memberships = Membership::with('customer.business')
        ->whereNull('expiry_notified_at')
        ->whereDate('ends_on', '>=', today())
        ->whereDate('ends_on', '<=', today()->addDays(3))
        ->whereHas('customer.pushSubscriptions')
        ->get()
        // Si ya renovó (tiene otro periodo que termina después), no hace falta avisarle.
        ->reject(fn (Membership $membership) => Membership::where('customer_id', $membership->customer_id)
            ->whereDate('ends_on', '>', $membership->ends_on)->exists());

    foreach ($memberships as $membership) {
        $membership->customer->notifyPush(
            'Tu membresía termina '.$day($membership->ends_on).'. Renuévala en la papelería para no perder tus beneficios.',
            '/membresia',
        );
        $membership->forceFill(['expiry_notified_at' => now()])->save();
    }

    $businesses = Business::whereDate('paid_until', '>=', today())
        ->whereDate('paid_until', '<=', today()->addDays(3))
        ->get()
        ->reject(fn (Business $business) => $business->expiry_notified_for?->isSameDay($business->paid_until));

    foreach ($businesses as $business) {
        StaffNotifier::send(
            $business->id,
            'Tu mensualidad de Lapicera',
            'Tu sistema funciona hasta '.$day($business->paid_until).'. Renueva tu pago con el administrador de Lapicera para no quedarte sin él.',
            '/inicio',
        );
        $business->forceFill(['expiry_notified_for' => $business->paid_until])->save();
    }

    $this->info("Membresías por vencer: {$memberships->count()}. Mensualidades por vencer: {$businesses->count()}.");
})->purpose('Avisa de las membresías de clientes y las mensualidades de Lapicera que vencen en tres días o menos');

Schedule::command('avisos:vencimientos')->hourly()->between('9:00', '20:00');

// Fase 7: la cuenta del administrador de Lapicera (el dueño de la plataforma, sin negocio).
Artisan::command('plataforma:admin', function () {
    $username = trim((string) $this->ask('Usuario'));
    if ($username === '' || User::where('username', $username)->exists()) {
        $this->error('Escribe un usuario que no exista todavía.');

        return 1;
    }

    $name = trim((string) $this->ask('Tu nombre'));
    $password = (string) $this->secret('Contraseña (mínimo 6)');
    if ($name === '' || strlen($password) < 6) {
        $this->error('Falta el nombre o la contraseña tiene menos de 6 caracteres.');

        return 1;
    }

    User::create([
        'business_id' => null, 'name' => $name, 'username' => $username,
        'password' => $password, 'role' => 'superadmin', 'active' => true,
    ]);
    $this->info("Listo: entra con «{$username}» en el login de Lapicera y verás el panel del administrador.");
})->purpose('Crea la cuenta del administrador de la plataforma Lapicera (genera IDs y renueva suscripciones)');
