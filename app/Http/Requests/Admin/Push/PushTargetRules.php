<?php

namespace App\Http\Requests\Admin\Push;

use App\Services\Push\PushTopics;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Shared target rules for sending and for the audience estimate. */
trait PushTargetRules
{
    protected function targetRules(): array
    {
        $topic = Rule::in(PushTopics::keys());

        return [
            'target' => ['required', 'string', 'in:topic,topics,user'],
            'topic' => ['required_if:target,topic', 'nullable', 'string', $topic],
            'topics' => ['required_if:target,topics', 'nullable', 'array', 'min:1', 'max:5'],
            'topics.*' => ['string', $topic, 'distinct'],
            'match' => ['nullable', 'string', 'in:all,any'],
            'exclude_topics' => ['nullable', 'array', 'max:4'],
            'exclude_topics.*' => ['string', $topic, 'distinct'],
            'user_id' => ['required_if:target,user', 'nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->input('target') !== 'topics') {
                return;
            }
            $include = (array) $this->input('topics', []);
            $exclude = (array) $this->input('exclude_topics', []);
            // FCM conditions allow at most 5 topics in total.
            if (count($include) + count($exclude) > 5) {
                $v->errors()->add('topics', 'أقصى حاجة 5 توبكس في الرسالة الواحدة (المختارة والمستبعدة مع بعض).');
            }
            if (array_intersect($include, $exclude)) {
                $v->errors()->add('exclude_topics', 'نفس التوبك مينفعش يبقى مختار ومستبعد.');
            }
        });
    }
}
