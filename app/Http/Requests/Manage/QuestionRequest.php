<?php

namespace App\Http\Requests\Manage;

use App\Enums\QuestionType;
use App\Models\Question;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A test question from the editor. Options are needed for select_one,
 * select_multiple (with the correct ones ticked) and pair (with their
 * matches); true_false and write carry the correct answer instead.
 */
class QuestionRequest extends FormRequest
{
    public const int MAX_OPTIONS = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = QuestionType::tryFrom((string) $this->input('type'));
        $usesOptions = in_array($type, [QuestionType::SelectOne, QuestionType::SelectMultiple, QuestionType::Pair], true);

        return [
            'type' => ['required', Rule::enum(QuestionType::class)],
            'prompt' => ['required', 'string', 'max:5000'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
            'correct_answer' => match ($type) {
                QuestionType::TrueFalse => ['required', Rule::in(['true', 'false'])],
                QuestionType::Write => ['required', 'string', 'max:1000'],
                default => ['nullable'],
            },
            'options' => $usesOptions
                ? ['required', 'array', 'min:2', 'max:'.self::MAX_OPTIONS]
                : ['nullable', 'array'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.label' => $usesOptions ? ['required', 'string', 'max:1000'] : ['nullable'],
            'options.*.match' => $type === QuestionType::Pair ? ['required', 'string', 'max:1000'] : ['nullable'],
            'options.*.is_correct' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $type = QuestionType::from((string) $this->input('type'));
            $options = collect((array) $this->input('options', []));
            $correct = $options->filter(fn ($option) => (bool) ($option['is_correct'] ?? false))->count();

            if ($type === QuestionType::SelectOne && $correct !== 1) {
                $validator->errors()->add('options', 'Pontosan egy helyes választ jelöljön meg.');
            }

            if ($type === QuestionType::SelectMultiple && $correct === 0) {
                $validator->errors()->add('options', 'Jelöljön meg legalább egy helyes választ.');
            }

            if (in_array($type, [QuestionType::SelectOne, QuestionType::SelectMultiple], true)) {
                $labels = $options->map(fn ($option) => mb_strtolower(trim((string) $option['label'])));

                if ($labels->unique()->count() !== $labels->count()) {
                    $validator->errors()->add('options', 'Két válaszlehetőség nem lehet azonos.');
                }
            }

            if ($type === QuestionType::Pair) {
                $labels = $options->map(fn ($option) => mb_strtolower(trim((string) $option['label'])));

                if ($labels->unique()->count() !== $labels->count()) {
                    $validator->errors()->add('options', 'Két pár bal oldala nem lehet azonos.');
                }
            }

            // Only the edited question's own options may be kept by id.
            $question = $this->route('question');
            $ownIds = $question instanceof Question ? $question->options()->pluck('id')->all() : [];

            foreach ($options as $option) {
                if (isset($option['id']) && ! in_array((int) $option['id'], $ownIds, true)) {
                    $validator->errors()->add('options', 'Ismeretlen válaszlehetőség. Töltse újra az oldalt.');

                    return;
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'prompt' => 'kérdés',
            'points' => 'pontszám',
            'correct_answer' => 'helyes válasz',
            'options' => 'válaszlehetőségek',
            'options.*.label' => 'válaszlehetőség',
            'options.*.match' => 'pár',
        ];
    }
}
