<?php

namespace App\Domain\AnimeDescriptions\Files;

use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\FactPartEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Reads the files written by the agents and refuses the ones with a wrong format.
 */
class AgentAnswers
{
    public function __construct(
        private readonly TaskFiles $files,
        private readonly TextChecker $checker,
    ) {}

    public function draft(AnimeDescription $description, int $number): string
    {
        return trim($this->read($description, "draft-{$number}.json", ['description' => ['required', 'string']])['description']);
    }

    /**
     * @return array{facts: list<array{text: string, part: string, sources: list<int>}>, names: list<array{use: string, who: string, variants: list<string>}>, conflicts: list<string>, enough: bool, missing: string}
     */
    public function facts(AnimeDescription $description): array
    {
        $data = $this->read($description, 'facts.json', [
            'enough' => ['required', 'boolean:strict'],
            'missing' => ['nullable', 'string'],
            'facts' => ['present', 'list', 'required_if:enough,true'],
            'facts.*.text' => ['required', 'string'],
            'facts.*.part' => ['required', Rule::enum(FactPartEnum::class)],
            'facts.*.sources' => ['required', 'list'],
            'facts.*.sources.*' => ['integer', 'between:1,' . count($description->sources)],
            'names' => ['present', 'list'],
            'names.*.use' => ['required', 'string'],
            'names.*.who' => ['present', 'nullable', 'string'],
            'names.*.variants' => ['present', 'list'],
            'names.*.variants.*' => ['string'],
            'conflicts' => ['present', 'list'],
            'conflicts.*' => ['string'],
        ]);

        return [
            'facts' => array_values(array_map(static fn (array $fact): array => ['text' => $fact['text'], 'part' => $fact['part'], 'sources' => array_values(array_map(intval(...), $fact['sources']))], $data['facts'])),
            'names' => array_values(array_map(static fn (array $name): array => ['use' => $name['use'], 'who' => (string) $name['who'], 'variants' => $name['variants']], $data['names'])),
            'conflicts' => $data['conflicts'],
            'enough' => $data['enough'],
            'missing' => (string) ($data['missing'] ?? ''),
        ];
    }

    /**
     * @return list<DescriptionProblem>
     */
    public function review(AnimeDescription $description, int $number, string $text): array
    {
        $file = "review-{$number}.json";
        $hash = $this->checker->hash($text);
        $data = $this->read($description, $file, [
            'text_hash' => ['required', 'string'],
            'problems' => ['present', 'list'],
            'problems.*.type' => ['required', Rule::enum(ProblemTypeEnum::class)],
            'problems.*.serious' => ['required', 'boolean:strict'],
            'problems.*.quote' => ['present', 'nullable', 'string'],
            'problems.*.comment' => ['required', 'string'],
            'problems.*.fix' => ['nullable', 'string'],
            'problems.*.replacement' => ['nullable', 'string'],
        ]);

        if (! hash_equals($hash, $data['text_hash'])) {
            throw new DescriptionException("Файл {$file} стосується іншого тексту: text_hash не збігається з draft-{$number}.json.");
        }

        return array_values(array_map(static fn (array $problem): DescriptionProblem => new DescriptionProblem(
            ProblemTypeEnum::from($problem['type']),
            $problem['serious'],
            (string) $problem['quote'],
            $problem['comment'],
            (string) ($problem['fix'] ?? ''),
            ProblemOriginEnum::Agent,
            $hash,
            $problem['replacement'] ?? null,
        ), $data['problems']));
    }

    /**
     * @param array<string, list<mixed>> $rules
     *
     * @return array<string, mixed>
     */
    private function read(AnimeDescription $description, string $file, array $rules): array
    {
        $data = $this->files->read($this->files->current($description), $file);
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new DescriptionException("Неправильний формат {$file}: " . implode(' ', $validator->errors()->all()));
        }

        return $data;
    }
}
