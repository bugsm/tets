<?php

use App\Models\User;
use App\Models\Opd;
use App\Models\Application;
use App\Models\VulnerabilityType;
use App\Models\BugReport;
use App\Models\DataRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mock(\App\Services\NotificationService::class, function ($mock) {
        $mock->shouldReceive('notifyBugReportSubmitted');
        $mock->shouldReceive('notifyBugReportStatusUpdate');
        $mock->shouldReceive('notifyDataRequestSubmitted');
        $mock->shouldReceive('notifyDataRequestStatusUpdate');
    });
});

// ============ MASTER DATA TESTS ============

test('can get list of OPD', function () {
    Opd::factory()->count(3)->create();

    $response = $this->getJson('/api/opd');

    $response->assertOk()
        ->assertJsonCount(3);
});

test('can get list of applications', function () {
    Application::factory()->count(3)->create();

    $response = $this->getJson('/api/applications');

    $response->assertOk()
        ->assertJsonCount(3);
});

test('can get list of vulnerability types', function () {
    VulnerabilityType::factory()->count(3)->create();

    $response = $this->getJson('/api/vulnerability-types');

    $response->assertOk()
        ->assertJsonCount(3);
});

// ============ HOME PAGE TEST ============

test('home page returns json', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertJson(['message' => 'SIPANDIK API']);
});
