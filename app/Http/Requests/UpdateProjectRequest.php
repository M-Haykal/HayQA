<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $project = $this->route('project');
        $method = $this->input('login_method', $project?->login_config['method'] ?? 'form');
        $hasSavedPassword = $method === 'google'
            ? filled($project?->login_config['google_password'] ?? null)
            : filled($project?->login_config['password'] ?? null);
        $loginEnabled = filled($this->input('login_url'));
        $requiredFor = fn (string $loginMethod) => Rule::requiredIf($loginEnabled && $method === $loginMethod);

        return [
            'name' => ['required', 'string', 'max:255'],
            'base_url' => ['required', 'url:http,https', 'max:2048'],
            'max_pages' => ['required', 'integer', 'min:1', 'max:500'],
            'max_depth' => ['required', 'integer', 'min:0', 'max:20'],
            'request_delay_ms' => ['required', 'integer', 'min:250', 'max:60000'],
            'respect_robots_txt' => ['boolean'],
            'ai_issue_enrichment' => ['boolean'],
            'login_url' => ['nullable', 'url:http,https', 'max:2048'],
            'login_method' => ['nullable', 'in:form,google'],
            'login_role' => ['nullable', 'string', 'alpha_dash', 'max:60', 'required_with:login_url'],
            'username_selector' => ['nullable', 'string', 'max:255', $requiredFor('form')],
            'password_selector' => ['nullable', 'string', 'max:255', $requiredFor('form')],
            'submit_selector' => ['nullable', 'string', 'max:255', $requiredFor('form')],
            'login_username' => ['nullable', 'string', 'max:255', $requiredFor('form')],
            'login_password' => ['nullable', 'string', 'max:4096', Rule::requiredIf($loginEnabled && $method === 'form' && ! $hasSavedPassword)],
            'google_button_selector' => ['nullable', 'string', 'max:255', $requiredFor('google')],
            'google_identifier_selector' => ['nullable', 'string', 'max:255'],
            'google_identifier_next_selector' => ['nullable', 'string', 'max:255'],
            'google_password_selector' => ['nullable', 'string', 'max:255'],
            'google_password_next_selector' => ['nullable', 'string', 'max:255'],
            'google_identifier' => ['nullable', 'string', 'max:320', $requiredFor('google')],
            'google_password' => ['nullable', 'string', 'max:4096', Rule::requiredIf($loginEnabled && $method === 'google' && ! $hasSavedPassword)],
        ];
    }
}
