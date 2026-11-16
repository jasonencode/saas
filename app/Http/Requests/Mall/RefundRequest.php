<?php

namespace App\Http\Requests\Mall;

use App\Enums\Mall\RefundReason;
use App\Enums\Mall\RefundType;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

class RefundRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => [
                'required',
                Rule::enum(RefundType::class),
            ],
            'reason' => [
                'required',
                Rule::enum(RefundReason::class),
            ],
            'reason_detail' => [
                'nullable',
                'string',
                'max:200',
            ],
            'freight_amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999999.99',
            ],
            'items' => [
                'required',
                'array',
                'min:1',
            ],
            'items.*.order_item_id' => [
                'required',
                'integer',
                'distinct',
            ],
            'items.*.qty' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => '退款类型必须选择',
            'type.Illuminate\Validation\Rules\Enum' => '退款类型不合法',
            'reason.required' => '退款原因必须选择',
            'reason.Illuminate\Validation\Rules\Enum' => '退款原因不合法',
            'reason_detail.max' => '退款原因详情最长200字符',
            'freight_amount.numeric' => '退货运费格式不正确',
            'freight_amount.min' => '退货运费不能小于0',
            'freight_amount.max' => '退货运费超出允许范围',
            'items.required' => '必须选择退款商品',
            'items.min' => '至少选择一个退款商品',
            'items.*.order_item_id.required' => '退款商品参数必须填写',
            'items.*.order_item_id.integer' => '退款商品参数有误',
            'items.*.order_item_id.distinct' => '退款商品不能重复提交',
            'items.*.qty.required' => '退款数量必须填写',
            'items.*.qty.integer' => '退款数量必须是整数',
            'items.*.qty.min' => '退款数量必须大于0',
        ];
    }
}
