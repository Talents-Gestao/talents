<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Tenancy\TenantManager;
use InvalidArgumentException;

/**
 * Questionários de percepção das boas-vindas (PRD 7.14): perguntas, escala e vídeo de cada público, vindos de
 * config/perception.php. Escala única de 1 a 4; respostas gravadas como lista {dimension, value} na ordem das
 * perguntas.
 */
final class PerceptionQuestionnaire
{
    public const OWNER = 'owner';

    public const EMPLOYEE = 'employee';

    /** @return list<array{dimension: string, text: string}> */
    public static function questions(string $audience): array
    {
        self::assertAudience($audience);

        return array_values(array_map(
            fn (array $q) => ['dimension' => (string) $q['dimension'], 'text' => (string) $q['text']],
            (array) config("perception.{$audience}.questions", []),
        ));
    }

    /** @return list<string> */
    public static function dimensions(string $audience): array
    {
        return array_column(self::questions($audience), 'dimension');
    }

    /** @return array<int, string> */
    public static function scale(): array
    {
        return (array) config('perception.scale');
    }

    public static function dimensionLabel(string $dimension): string
    {
        return (string) (config("perception.dimensions.{$dimension}") ?? $dimension);
    }

    /** Falso enquanto o enunciado ou alguma pergunta do público ainda tiver texto marcado como «PROVISÓRIO». */
    public static function isReady(string $audience): bool
    {
        self::assertAudience($audience);
        $texts = [(string) config("perception.{$audience}.intro"), ...array_column(self::questions($audience), 'text')];

        foreach ($texts as $text) {
            if (str_contains($text, 'PROVISÓRIO')) {
                return false;
            }
        }

        return true;
    }

    /** Verdadeiro quando o público tem vídeo e ele não está marcado como provisório (`video.provisional`). */
    public static function hasFinalVideo(string $audience): bool
    {
        $video = self::video($audience);

        return ! empty($video['src']) && empty($video['provisional']);
    }

    /**
     * Só o vídeo do fluxo, sem enunciado nem perguntas: o colaborador assiste e segue para a pesquisa NR-1 enquanto as
     * 7 perguntas não estão prontas.
     *
     * @return array<string, mixed>
     */
    public static function videoOnlyPayload(string $audience): array
    {
        return ['audience' => $audience, 'video' => self::payload($audience)['video'], 'intro' => '', 'questions' => [], 'scale' => []];
    }

    /** @return array<string, mixed> */
    private static function video(string $audience): array
    {
        self::assertAudience($audience);

        return (array) config("perception.{$audience}.video_by_tenant.".TenantManager::currentKey(), config("perception.{$audience}.video", []));
    }

    /**
     * Dados do fluxo para a tela: vídeo, enunciado, perguntas e escala.
     *
     * @return array<string, mixed>
     */
    public static function payload(string $audience): array
    {
        self::assertAudience($audience);
        $video = self::video($audience);
        $asset = fn (?string $path) => $path ? asset($path) : null;

        return [
            'audience' => $audience,
            'video' => [
                'src' => $asset($video['src'] ?? null),
                'poster' => $asset($video['poster'] ?? null),
                'captions' => $asset($video['captions'] ?? null),
            ],
            'intro' => (string) config("perception.{$audience}.intro"),
            'questions' => self::questions($audience),
            'scale' => collect(self::scale())
                ->map(fn (string $label, int $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function rules(string $audience): array
    {
        $dimensions = self::dimensions($audience);
        $values = array_keys(self::scale());
        $rules = [
            'answers' => ['required', 'array:'.implode(',', $dimensions), 'size:'.count($dimensions)],
        ];
        foreach ($dimensions as $dimension) {
            $rules["answers.{$dimension}"] = ['required', 'integer', 'between:'.min($values).','.max($values)];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'answers.required' => 'Responda todas as perguntas.',
            'answers.array' => 'Responda só as perguntas do questionário.',
            'answers.size' => 'Responda todas as perguntas.',
            'answers.*.required' => 'Responda todas as perguntas.',
            'answers.*.integer' => 'Escolha uma das opções da escala.',
            'answers.*.between' => 'Escolha uma das opções da escala.',
        ];
    }

    /**
     * @param  array<string, int|string>  $answers  dimensão => valor (já validado)
     * @return list<array{dimension: string, value: int}>
     */
    public static function normalize(string $audience, array $answers): array
    {
        return array_map(
            fn (string $dimension) => ['dimension' => $dimension, 'value' => (int) $answers[$dimension]],
            self::dimensions($audience),
        );
    }

    private static function assertAudience(string $audience): void
    {
        if (! in_array($audience, [self::OWNER, self::EMPLOYEE], true)) {
            throw new InvalidArgumentException("Público de percepção desconhecido: {$audience}");
        }
    }
}
