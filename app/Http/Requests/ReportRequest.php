<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Reports\ReportFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'channel' => ['nullable', Rule::enum(Channel::class)],
        ];
    }

    public function filters(): ReportFilters
    {
        return new ReportFilters(
            from: $this->string('from')->value(),
            to: $this->string('to')->value(),
            channel: $this->enum('channel', Channel::class),
        );
    }
}
