<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkerIssueRequest extends FormRequest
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
        $testRunId = $this->route('testRun')->id;

        return [
            'page_result_id' => [
                'nullable',
                'integer',
                Rule::exists('page_results', 'id')->where(fn ($query) => $query->where('test_run_id', $testRunId)),
            ],
            'type' => ['required', Rule::in(['broken_link', 'console_error', 'failed_request', 'http_error', 'redirect_loop'])],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'status' => ['nullable', 'integer', 'between:100,599'],
            'message' => ['required', 'string', 'max:4000'],
            'detail' => ['nullable', 'array'],
        ];
    }
}
