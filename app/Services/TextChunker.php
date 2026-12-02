<?php

namespace App\Services;

class TextChunker
{
    protected int $chunkSize;
    protected int $overlap;

    public function __construct(?int $chunkSize = null, ?int $overlap = null)
    {
        $this->chunkSize = $chunkSize ?? config('rag.chunking.size', 800);
        $this->overlap = $overlap ?? config('rag.chunking.overlap', 150);
    }

    /**
     * Split raw text into overlapping chunks.
     *
     * Splits on paragraph/sentence boundaries where possible instead of
     * cutting mid-sentence, then packs sentences together up to chunkSize,
     * carrying the last `overlap` characters into the next chunk so context
     * isn't lost at chunk edges.
     *
     * Returns an array of plain strings.
     */
    public function chunk(string $text): array
    {
        $text = $this->normalize($text);

        if ($text === '') {
            return [];
        }

        // Split into sentences (simple heuristic — good enough for handbooks/guidelines).
        $sentences = preg_split('/(?<=[.?!])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        $chunks = [];
        $current = '';

        foreach ($sentences as $sentence) {
            if (mb_strlen($current) + mb_strlen($sentence) + 1 > $this->chunkSize && $current !== '') {
                $chunks[] = trim($current);

                // Start next chunk with the tail of the previous one, for overlap/context continuity.
                $current = mb_substr($current, max(0, mb_strlen($current) - $this->overlap));
            }

            $current .= ($current === '' ? '' : ' ') . $sentence;

            // Handle sentences longer than chunkSize on their own (rare, but possible with tables/lists).
            while (mb_strlen($current) > $this->chunkSize * 1.5) {
                $chunks[] = trim(mb_substr($current, 0, $this->chunkSize));
                $current = mb_substr($current, $this->chunkSize - $this->overlap);
            }
        }

        if (trim($current) !== '') {
            $chunks[] = trim($current);
        }

        return array_values(array_filter($chunks, fn ($c) => mb_strlen(trim($c)) > 0));
    }

    protected function normalize(string $text): string
    {
        // Collapse excess whitespace/newlines that PDF/DOCX extraction often produces.
        $text = preg_replace('/[ \t]+/u', ' ', $text);
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }
}
