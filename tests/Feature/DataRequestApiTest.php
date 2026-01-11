<?php

use App\Models\User;
use App\Models\Opd;
use App\Models\DataRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mock(\App\Services\NotificationService::class, function ($mock) {
        $mock->shouldReceive('notifyDataRequestSubmitted');
        $mock->shouldReceive('notifyDataRequestStatusUpdate');
    });
});

test('user can create data request', function () {
    $user = User::factory()->create();
    $opd = Opd::factory()->create();

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/data-requests', [
        'opd_id' => $opd->id,
        'nama_data' => 'Data Statistik Kependudukan',
        'tujuan_penggunaan' => 'Untuk keperluan penelitian akademis dan analisis data demografi.',
        'format_data' => ['excel', 'pdf'],
    ]);

    $response->assertStatus(201)
        ->assertJson(['message' => 'Data request created successfully']);

    $this->assertDatabaseHas('data_requests', [
        'nama_data' => 'Data Statistik Kependudukan',
        'user_id' => $user->id,
    ]);
});

test('data request requires mandatory fields', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/data-requests', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['nama_data', 'tujuan_penggunaan', 'format_data']);
});

test('user can view their data requests', function () {
    $user = User::factory()->create();
    DataRequest::factory()->count(3)->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/data-requests');

    $response->assertOk()
        ->assertJsonPath('total', 3);
});

test('user can view single data request', function () {
    $user = User::factory()->create();
    $dataRequest = DataRequest::factory()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson("/api/data-requests/{$dataRequest->id}");

    $response->assertOk()
        ->assertJson(['id' => $dataRequest->id]);
});

test('admin can view all data requests', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DataRequest::factory()->count(5)->create();

    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/admin/data-requests');

    $response->assertOk();
});

test('admin can update data request status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $dataRequest = DataRequest::factory()->create(['status' => 'diajukan']);

    Sanctum::actingAs($admin);

    $response = $this->patchJson("/api/admin/data-requests/{$dataRequest->id}/status", [
        'status' => 'diproses',
        'catatan' => 'Permintaan sedang diproses',
    ]);

    $response->assertOk();

    $this->assertDatabaseHas('data_requests', [
        'id' => $dataRequest->id,
        'status' => 'diproses',
    ]);
});

test('admin can reject data request with reason', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $dataRequest = DataRequest::factory()->create(['status' => 'diajukan']);

    Sanctum::actingAs($admin);

    $response = $this->patchJson("/api/admin/data-requests/{$dataRequest->id}/status", [
        'status' => 'ditolak',
        'catatan' => 'Tidak memenuhi syarat',
        'alasan_penolakan' => 'Data yang diminta bersifat rahasia',
    ]);

    $response->assertOk();

    $this->assertDatabaseHas('data_requests', [
        'id' => $dataRequest->id,
        'status' => 'ditolak',
    ]);
});
