<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\Test;

/**
 * Test questions from JSON: an array of questions, each like
 *
 *   {"type": "select_one", "prompt": "…", "points": 1,
 *    "options": ["A", "B", "C"], "answer": "B"}
 *
 * - true_false: "answer" is true/false (or "igaz"/"hamis");
 * - write: "answer" is the expected text;
 * - select_one / select_multiple: "options" are the choices, "answer" is
 *   the correct choice (or a list of them);
 * - pair: "pairs" is a list of {"key": "…", "value": "…"}.
 *
 * "question" is accepted instead of "prompt"; "points" defaults to 1.
 * Used by the ZIP course import (lenient: unreadable questions are skipped)
 * and by the module editor's JSON import (validated first).
 */
class TestJsonImporter
{
    public const MAX_QUESTIONS = 200;

    /**
     * Everything wrong with the decoded JSON, in Hungarian, for the editor.
     *
     * @return list<string>
     */
    public function validate(mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return ['A fájlnak kérdések listáját (JSON tömböt) kell tartalmaznia.'];
        }

        if ($items === []) {
            return ['A fájl nem tartalmaz kérdést.'];
        }

        if (count($items) > self::MAX_QUESTIONS) {
            return ['Egy fájlban legfeljebb '.self::MAX_QUESTIONS.' kérdés lehet.'];
        }

        $errors = [];
        foreach ($items as $index => $item) {
            foreach ($this->questionErrors($item) as $error) {
                $errors[] = ($index + 1).'. kérdés: '.$error;
            }
        }

        return $errors;
    }

    /**
     * Add the questions after the test's existing ones.
     *
     * @param  array<mixed>  $items
     * @return int The number of questions added.
     */
    public function import(Test $test, array $items): int
    {
        $order = (int) $test->questions()->max('order');
        $added = 0;

        foreach (array_values($items) as $item) {
            if (is_array($item) && $this->addQuestion($test, $item, $order + 1)) {
                $order++;
                $added++;
            }
        }

        return $added;
    }

    /** @return list<string> */
    private function questionErrors(mixed $item): array
    {
        if (! is_array($item) || array_is_list($item)) {
            return ['nem kérdés objektum.'];
        }

        $type = QuestionType::tryFrom((string) ($item['type'] ?? ''));
        if ($type === null) {
            return ['ismeretlen típus („type”): true_false, write, select_one, select_multiple vagy pair lehet.'];
        }

        $errors = [];
        $prompt = $item['prompt'] ?? $item['question'] ?? null;
        if (! is_string($prompt) || trim($prompt) === '' || mb_strlen($prompt) > 5000) {
            $errors[] = 'hiányzik a kérdés szövege („prompt”), vagy hosszabb 5000 karakternél.';
        }

        $points = $item['points'] ?? 1;
        if (! is_int($points) || $points < 1 || $points > 100) {
            $errors[] = 'a pontszám („points”) 1 és 100 közötti egész szám legyen.';
        }

        $answer = $item['answer'] ?? null;

        switch ($type) {
            case QuestionType::TrueFalse:
                if (! is_bool($answer) && ! in_array(strtolower((string) (is_scalar($answer) ? $answer : '')), ['true', 'false', 'igaz', 'hamis'], true)) {
                    $errors[] = 'a válasz („answer”) true vagy false legyen.';
                }
                break;

            case QuestionType::Write:
                if (! is_string($answer) || trim($answer) === '' || mb_strlen($answer) > 1000) {
                    $errors[] = 'hiányzik a helyes válasz („answer”).';
                }
                break;

            case QuestionType::SelectOne:
            case QuestionType::SelectMultiple:
                $options = $item['options'] ?? null;
                if (! is_array($options) || count($options) < 2 || array_filter($options, fn ($o) => ! is_string($o) || trim($o) === '') !== []) {
                    $errors[] = 'legalább két válaszlehetőség („options”) kell, mindegyik szöveg.';
                    break;
                }

                $correct = is_array($answer) ? $answer : [$answer];
                $unknown = array_filter($correct, fn ($a) => ! is_string($a) || ! in_array($a, $options, true));
                if ($correct === [] || $answer === null || $unknown !== []) {
                    $errors[] = 'a helyes válasz („answer”) a válaszlehetőségek egyike legyen, szó szerint.';
                } elseif ($type === QuestionType::SelectOne && count($correct) !== 1) {
                    $errors[] = 'egyválasztós kérdésnek pontosan egy helyes válasza lehet.';
                }
                break;

            case QuestionType::Pair:
                $pairs = $item['pairs'] ?? null;
                $valid = is_array($pairs) && count($pairs) >= 2 && array_filter($pairs, fn ($p) => ! is_array($p)
                    || ! is_string($p['key'] ?? null) || trim($p['key']) === ''
                    || ! is_string($p['value'] ?? null) || trim($p['value']) === '') === [];
                if (! $valid) {
                    $errors[] = 'legalább két pár („pairs”) kell, mindegyik {"key": "…", "value": "…"} alakú.';
                }
                break;
        }

        return $errors;
    }

    /**
     * @param  array<mixed>  $item
     */
    private function addQuestion(Test $test, array $item, int $order): bool
    {
        $type = QuestionType::tryFrom((string) ($item['type'] ?? ''));

        if ($type === null) {
            return false;
        }

        $correctAnswer = match ($type) {
            QuestionType::TrueFalse => $this->normaliseTrueFalse($item['answer'] ?? false),
            QuestionType::Write => (string) ($item['answer'] ?? ''),
            default => null,
        };

        $question = $test->questions()->create([
            'type' => $type,
            'prompt' => (string) ($item['prompt'] ?? $item['question'] ?? ''),
            'points' => (int) ($item['points'] ?? 1),
            'order' => $order,
            'correct_answer' => $correctAnswer,
        ]);

        if ($type === QuestionType::SelectOne || $type === QuestionType::SelectMultiple) {
            $correctAnswers = array_map('strval', (array) ($item['answer'] ?? []));

            foreach (array_values((array) ($item['options'] ?? [])) as $optionIndex => $label) {
                $question->options()->create([
                    'label' => (string) $label,
                    'is_correct' => in_array((string) $label, $correctAnswers, true),
                    'order' => $optionIndex + 1,
                ]);
            }
        } elseif ($type === QuestionType::Pair) {
            foreach (array_values((array) ($item['pairs'] ?? [])) as $optionIndex => $pair) {
                [$label, $match] = is_array($pair)
                    ? [(string) ($pair['key'] ?? ''), (string) ($pair['value'] ?? '')]
                    : [(string) $optionIndex, (string) $pair];

                $question->options()->create([
                    'label' => $label,
                    'match' => $match,
                    'is_correct' => false,
                    'order' => $optionIndex + 1,
                ]);
            }
        }

        return true;
    }

    private function normaliseTrueFalse(mixed $answer): string
    {
        if (is_bool($answer)) {
            return $answer ? 'true' : 'false';
        }

        return in_array(strtolower(is_scalar($answer) ? (string) $answer : ''), ['true', 'igaz', 'yes', 'igen', '1'], true) ? 'true' : 'false';
    }
}
