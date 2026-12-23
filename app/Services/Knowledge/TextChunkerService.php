<?php

namespace App\Services\Knowledge;

class TextChunkerService
{
    /**
     * Split extracted document text into overlapping chunks.
     *
     * @return array<int, array{index: int, content: string, token_count: int}>
     */
    public function chunk(string $text, int $maxChars = 1200, int $overlapChars = 200): array
    {
        $normalized = preg_replace("/\r\n|\r/", "\n", trim($text)) ?? '';
        if ($normalized === '') {
            return [];
        }

        $length = mb_strlen($normalized);
        $chunks = [];
        $offset = 0;
        $index = 0;

        while ($offset < $length) {
            $slice = mb_substr($normalized, $offset, $maxChars);

            if ($offset + $maxChars < $length) {
                $lastBreak = max(
                    mb_strrpos($slice, "\n") ?: 0,
                    mb_strrpos($slice, '. ') ?: 0
                );
                if ($lastBreak > (int) ($maxChars * 0.5)) {
                    $slice = mb_substr($slice, 0, $lastBreak + 1);
                }
            }

            $content = trim($slice);
            if ($content !== '') {
                $chunks[] = [
                    'index' => $index++,
                    'content' => $content,
                    'token_count' => max(1, (int) ceil(mb_strlen($content) / 4)),
                ];
            }

            $step = max(200, mb_strlen($slice) - $overlapChars);
            $offset += $step;
        }

        return $chunks;
    }
}
