<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Test;
use Illuminate\Support\Facades\DB;

/**
 * Creates and updates test questions from the editor (ADR-0009).
 *
 * Options keep their ids when they are edited, because a saved select_one,
 * select_multiple or pair answer refers to option ids: unchanged options
 * then still read correctly on earlier attempts' results.
 */
class QuestionWriter
{
    /**
     * @param  array<string, mixed>  $data  Validated by QuestionRequest.
     */
    public function save(Test $test, ?Question $question, array $data): Question
    {
        return DB::transaction(function () use ($test, $question, $data): Question {
            $type = QuestionType::from((string) $data['type']);

            $attributes = [
                'type' => $type,
                'prompt' => (string) $data['prompt'],
                'points' => (int) $data['points'],
                'correct_answer' => match ($type) {
                    QuestionType::TrueFalse, QuestionType::Write => (string) ($data['correct_answer'] ?? ''),
                    default => null,
                },
            ];

            if ($question === null) {
                $question = $test->questions()->create($attributes + [
                    'order' => ((int) $test->questions()->max('order')) + 1,
                ]);
            } else {
                $question->update($attributes);
            }

            // validated() may list the options out of order (keys of the rows
            // that carry an id come first), so restore the submitted order.
            $options = (array) ($data['options'] ?? []);
            ksort($options);

            $this->syncOptions($question, $type, array_values($options));

            return $question;
        });
    }

    /**
     * @param  list<mixed>  $options
     */
    private function syncOptions(Question $question, QuestionType $type, array $options): void
    {
        $usesOptions = in_array($type, [QuestionType::SelectOne, QuestionType::SelectMultiple, QuestionType::Pair], true);

        if (! $usesOptions) {
            $question->options()->delete();

            return;
        }

        $keptIds = [];

        foreach ($options as $index => $option) {
            $option = (array) $option;
            $attributes = [
                'label' => (string) ($option['label'] ?? ''),
                'match' => $type === QuestionType::Pair ? (string) ($option['match'] ?? '') : null,
                'is_correct' => $type !== QuestionType::Pair && (bool) ($option['is_correct'] ?? false),
                'order' => $index + 1,
            ];

            $existing = isset($option['id']) ? $question->options()->whereKey($option['id'])->first() : null;

            if ($existing !== null) {
                $existing->update($attributes);
                $keptIds[] = $existing->id;
            } else {
                $keptIds[] = $question->options()->create($attributes)->id;
            }
        }

        $question->options()->whereNotIn('id', $keptIds)->delete();
    }
}
