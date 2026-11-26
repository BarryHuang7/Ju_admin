<?php

declare(strict_types=1);

namespace App\Validation\Api;

use Hyperf\Validation\Request\FormRequest;

class LoginRequest extends FormRequest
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
     */
    public function rules(): array
    {
        return [
            'member_name' => 'required|string|max:255',
            'password' => 'required|string',
            'verify_code' => 'required|string|max:6',
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     */
    public function messages(): array
    {
        return [
            'member_name.required' => '邮箱不能为空',
            'password.required' => '密码不能为空',
            'verify_code.required' => '验证码不能为空',
            'verification_code.max' => '验证码为6位',
        ];
    }
}
