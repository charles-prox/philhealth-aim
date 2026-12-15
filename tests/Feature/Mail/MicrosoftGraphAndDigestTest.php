<?php

use App\Mail\Transport\MicrosoftGraphTransport;
use App\Models\Employee;
use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use App\Models\User;
use App\Notifications\DailyDocumentAgingDigestNotification;
use App\Notifications\IncomingTransmittalNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mime\Email;

uses(RefreshDatabase::class);

test('MicrosoftGraphTransport fetches and caches Entra ID token and posts Graph sendMail payload', function () {
    Cache::flush();

    Http::fake([
        'https://login.microsoftonline.com/tenant-123/oauth2/v2.0/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 3599,
            'access_token' => 'fake-graph-token-abc',
        ], 200),
        'https://graph.microsoft.com/v1.0/users/aim-noreply%40philhealth.gov.ph/sendMail' => Http::response('', 202),
    ]);

    $transport = new MicrosoftGraphTransport(
        tenantId: 'tenant-123',
        clientId: 'client-456',
        clientSecret: 'secret-789',
        senderEmail: 'aim-noreply@philhealth.gov.ph',
        saveToSentItems: false,
    );

    $email = (new Email)
        ->from('aim-noreply@philhealth.gov.ph')
        ->to('officer@philhealth.gov.ph')
        ->subject('PhilHealth AIM Test')
        ->html('<p>Hello Officer</p>');

    $transport->send($email);
    $transport->send($email);

    // Token endpoint should only be called once (second send uses cached token)
    Http::assertSentCount(3);

    Http::assertSent(function ($request) {
        if ($request->url() !== 'https://graph.microsoft.com/v1.0/users/aim-noreply%40philhealth.gov.ph/sendMail') {
            return false;
        }

        return $request->hasHeader('Authorization', 'Bearer fake-graph-token-abc')
            && $request['message']['subject'] === 'PhilHealth AIM Test'
            && $request['message']['body']['contentType'] === 'HTML'
            && $request['message']['toRecipients'][0]['emailAddress']['address'] === 'officer@philhealth.gov.ph'
            && $request['saveToSentItems'] === false;
    });
});

test('IncomingTransmittalNotification respects MAIL_NOTIFICATIONS_ENABLED toggle', function () {
    $user = User::factory()->create(['email' => 'budget.officer@philhealth.gov.ph']);
    $trm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-8801',
        'stage' => 'CU_TO_BUDGET',
        'from_office' => 'Comptrollership Unit',
        'to_office' => 'Budget Officer',
        'forwarded_at' => now(),
        'status' => 'IN_TRANSIT',
    ]);

    $notification = new IncomingTransmittalNotification($trm);

    config(['mail.notifications_enabled' => false]);
    expect($notification->via($user))->toBe(['database']);

    config(['mail.notifications_enabled' => true]);
    expect($notification->via($user))->toBe(['database', 'mail']);

    $mail = $notification->toMail($user);
    expect($mail->subject)->toContain('TRM-2026-8801');
});

test('aim:send-aging-digests sends digest emails only to officers with pending receipt or stale documents', function () {
    Notification::fake();
    config(['mail.notifications_enabled' => true]);

    Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Manila')); // Tuesday

    Role::firstOrCreate(['name' => 'CU Admin Officer']);

    $cuEmp = Employee::create([
        'id' => 9301,
        'emp_number' => 'EMP-9301',
        'fullname' => 'Marlon CU Officer',
        'designation' => 'CU Admin Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'CU',
    ]);
    $cuUser = User::factory()->create([
        'employee_id' => $cuEmp->id,
        'email' => 'marlon.cu@philhealth.gov.ph',
        'is_active' => true,
    ]);
    $cuUser->assignRole('CU Admin Officer');

    $idleUser = User::factory()->create([
        'email' => 'idle.staff@philhealth.gov.ph',
        'is_active' => true,
    ]);

    // Stale CU_PROCESSING folder received 3 working days ago (Thu Dec 10 -> Fri, Mon, Tue = 3d)
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $staleFolder = ProcurementFolder::create([
            'tracking_number' => 'TRK-STALE-001',
            'pr_number' => '2612PR-901',
            'status' => 'CU_PROCESSING',
            'cu_received_at' => Carbon::parse('2026-12-10 09:00:00', 'Asia/Manila'),
            'cu_received_by_id' => $cuEmp->id,
            'overall_purpose' => 'Office Printer Toners',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // Pending incoming transmittal forwarded 2 working days ago (Fri Dec 11 -> Mon, Tue = 2d)
    $pendingTrm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-8802',
        'stage' => 'GSU_TO_CU',
        'from_office' => 'GSU',
        'to_office' => 'Comptrollership Unit',
        'to_role' => 'CU Admin Officer',
        'forwarded_at' => Carbon::parse('2026-12-11 10:00:00', 'Asia/Manila'),
        'status' => 'IN_TRANSIT',
    ]);
    $pendingTrm->folders()->attach($staleFolder->id, ['receive_status' => 'PENDING']);

    Artisan::call('aim:send-aging-digests', ['--stale-days' => 2, '--pending-days' => 1]);

    Notification::assertSentTo($cuUser, DailyDocumentAgingDigestNotification::class, function ($notif) {
        return count($notif->pendingTransmittals) === 1
            && $notif->pendingTransmittals[0]['transmittal_number'] === 'TRM-2026-8802'
            && count($notif->staleOnDesk) === 1
            && $notif->staleOnDesk[0]['ref'] === '2612PR-901';
    });

    Notification::assertNotSentTo($idleUser, DailyDocumentAgingDigestNotification::class);

    Carbon::setTestNow();
});
