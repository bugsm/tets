<?php

use App\Models\User;
use App\Models\Opd;
use App\Models\Application;
use App\Models\VulnerabilityType;
use App\Models\BugReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mock(\App\Services\NotificationService::class, function ($mock) {
        $mock->shouldReceive('notifyBugReportSubmitted');
        $mock->shouldReceive('notifyBugReportStatusUpdate');
    });
});

test('user can create bug report', function () {
    $user = User::factory()->create();
    $application = Application::factory()->create();
    $vulnerability = VulnerabilityType::factory()->create();

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/bug-reports', [
        'application_id' => $application->id,
        'vulnerability_type_id' => $vulnerability->id,
        'judul' => 'SQL Injection pada Login',
        'deskripsi' => 'Ditemukan celah SQL injection pada form login aplikasi.',
        'tanggal_kejadian' => now()->subDay()->format('Y-m-d'),
    ]);

    $response->assertStatus(201)
        ->assertJson(['message' => 'Bug report created successfully']);

    $this->assertDatabaseHas('bug_reports', [
        'judul' => 'SQL Injection pada Login',
        'user_id' => $user->id,
    ]);
});

test('bug report requires all mandatory fields', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/bug-reports', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['application_id', 'vulnerability_type_id', 'judul', 'deskripsi', 'tanggal_kejadian']);
});

test('user can view their bug reports', function () {
    $user = User::factory()->create();
    BugReport::factory()->count(3)->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/bug-reports');

    $response->assertOk()
        ->assertJsonPath('total', 3);
});

test('user can view single bug report', function () {
    $user = User::factory()->create();
    $bugReport = BugReport::factory()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson("/api/bug-reports/{$bugReport->id}");

    $response->assertOk()
        ->assertJson(['id' => $bugReport->id]);
});

test('user cannot view other users bug report', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $bugReport = BugReport::factory()->create(['user_id' => $otherUser->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson("/api/bug-reports/{$bugReport->id}");

    $response->assertStatus(403);
});

test('admin can view all bug reports', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    BugReport::factory()->count(5)->create();

    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/admin/bug-reports');

    $response->assertOk();
});

test('admin can update bug report status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $bugReport = BugReport::factory()->create(['status' => 'diajukan']);

    Sanctum::actingAs($admin);

    $response = $this->patchJson("/api/admin/bug-reports/{$bugReport->id}/status", [
        'status' => 'diverifikasi',
        'catatan' => 'Bug telah diverifikasi',
    ]);

    $response->assertOk();

    $this->assertDatabaseHas('bug_reports', [
        'id' => $bugReport->id,
        'status' => 'diverifikasi',
    ]);
});

test('non-admin cannot access admin endpoints', function () {
    $user = User::factory()->create(['role' => 'user']);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/admin/bug-reports');

    $response->assertStatus(403);
});
