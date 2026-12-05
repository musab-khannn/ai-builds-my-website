<?php

namespace App\Services\Research;

use App\Models\Upload;
use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Turns an uploaded file into text the fact extractor can quote from.
 * - Text PDFs: parsed locally (free, exact).
 * - Scanned PDFs and photos: the model transcribes the visible text (e.g. a photographed price list).
 */
class FileReader
{
    public function __construct(private AiClient $ai) {}

    public function read(Upload $upload): string
    {
        $path = Storage::disk('local')->path($upload->path);

        if ($upload->kind === 'text') {
            return mb_substr((string) file_get_contents($path), 0, 30000);
        }

        if ($upload->kind === 'pdf') {
            try {
                $text = trim((new Parser)->parseFile($path)->getText());
            } catch (Throwable) {
                $text = '';
            }
            if (mb_strlen($text) > 40) {
                return mb_substr($text, 0, 30000);
            }
            // Scanned PDF with no text layer: let the model read it.
            return $this->transcribe($upload, $path, 'application/pdf');
        }

        return $this->transcribe($upload, $path, $upload->mime ?: 'image/jpeg');
    }

    private function transcribe(Upload $upload, string $path, string $mime): string
    {
        $system = 'You transcribe documents for a website builder. Copy text exactly as it appears. Never add information that is not visible.';
        $prompt = <<<TXT
        File name: {$upload->original_name}
        1. "visible_text": copy every piece of readable text in this file exactly (keep prices, phone numbers and line breaks). Empty string if there is no text.
        2. "description": one neutral sentence describing what the image shows (no marketing words).
        3. "good_for_gallery": true if this is a photo that would look good on the business website (products, shop, food, work), false for documents, screenshots, logos or price lists.
        Return JSON: {"visible_text": "...", "description": "...", "good_for_gallery": true}
        TXT;

        try {
            $out = $this->ai->json('transcribe_file', $system, $prompt, [], [['mime' => $mime, 'path' => $path]]);
        } catch (Throwable $e) {
            return '';
        }

        if ($upload->kind === 'image') {
            $upload->use_in_gallery = (bool) ($out['good_for_gallery'] ?? false);
            $upload->save();
        }

        return trim(($out['visible_text'] ?? '')."\n".(($out['description'] ?? '') ? 'Photo: '.$out['description'] : ''));
    }
}
