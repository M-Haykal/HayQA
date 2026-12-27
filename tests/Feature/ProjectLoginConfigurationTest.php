<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectLoginConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_login_credentials_are_encrypted_at_rest_and_not_rendered_in_html(): void
    {
        $password = 'private-password-for-test';
        $response = $this->post(route('projects.store'), [
            'name' => 'Private QA target',
            'base_url' => 'https://example.test',
            'max_pages' => 10,
            'max_depth' => 2,
            'request_delay_ms' => 500,
            'respect_robots_txt' => '1',
            'login_url' => 'https://example.test/login',
            'login_role' => 'reviewer',
            'username_selector' => '#username',
            'password_selector' => '#password',
            'submit_selector' => 'button[type=submit]',
            'login_username' => 'qa-user',
            'login_password' => $password,
        ]);

        $response->assertRedirect(route('projects.index'))->assertDontSee($password);
        $project = Project::query()->where('name', 'Private QA target')->firstOrFail();
        $storedCiphertext = app(DatabaseManager::class)
            ->table('projects')
            ->where('id', $project->id)
            ->value('login_config');

        $this->assertIsString($storedCiphertext);
        $this->assertStringNotContainsString($password, $storedCiphertext);
        $this->assertSame($password, $project->login_config['password']);

        $this->get(route('projects.edit', $project))
            ->assertOk()
            ->assertDontSee($password);
    }

    public function test_google_login_identifier_and_password_are_encrypted_in_project_config(): void
    {
        $password = 'private-google-password-for-test';
        $response = $this->post(route('projects.store'), [
            'name' => 'Google QA target',
            'base_url' => 'https://example.test',
            'max_pages' => 10,
            'max_depth' => 2,
            'request_delay_ms' => 500,
            'login_url' => 'https://example.test/login',
            'login_method' => 'google',
            'login_role' => 'reviewer',
            'google_button_selector' => '#google-login',
            'google_identifier' => '+628123456789',
            'google_password' => $password,
        ]);

        $response->assertRedirect(route('projects.index'))->assertDontSee($password);
        $project = Project::query()->where('name', 'Google QA target')->firstOrFail();
        $storedCiphertext = app(DatabaseManager::class)
            ->table('projects')
            ->where('id', $project->id)
            ->value('login_config');

        $this->assertIsString($storedCiphertext);
        $this->assertStringNotContainsString($password, $storedCiphertext);
        $this->assertSame('+628123456789', $project->login_config['google_identifier']);
        $this->assertSame($password, $project->login_config['google_password']);
        $this->assertSame('input[type="email"], input[type="text"], #identifierId', $project->login_config['google_identifier_selector']);
        $this->assertSame('#identifierNext', $project->login_config['google_identifier_next_selector']);
        $this->assertSame('input[type="password"]', $project->login_config['google_password_selector']);
        $this->assertSame('#passwordNext', $project->login_config['google_password_next_selector']);
        $this->get(route('projects.edit', $project))->assertOk()->assertDontSee($password);
    }
}
