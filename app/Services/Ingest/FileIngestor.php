<?php

namespace App\Services\Ingest;

use App\Models\Source;
use App\Services\Ai\AiException;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\Storage;

/** Turns an uploaded file (PDF, price list, photo...) into text the extractor can read. */
class FileIngestor
{
    public function __construct(private GeminiClient $ai) {}

    public function ingest(Source $s): void
    {
        $path = Storage::disk('local')->path($s->path);
        $ext = strtolower(pathinfo($s->label, PATHINFO_EXTENSION));

        try {
            if ($s->type === 'image') {
                $this->image($s, $path);
            } elseif ($ext === 'pdf') {
                $this->pdf($s, $path);
            } elseif (in_array($ext, ['txt', 'md', 'csv', 'json', 'tsv', 'html', 'htm'], true)) {
                $text = file_get_contents($path);
                $text = in_array($ext, ['html', 'htm'], true) ? trim(preg_replace('/\s+/', ' ', strip_tags($text))) : $text;
                $s->update(['text' => mb_substr($text, 0, 40000), 'status' => 'ok']);
            } else {
                $s->update(['status' => 'failed', 'error' => "Unsupported file type .$ext (use PDF, TXT, CSV or an image)."]);
            }
        } catch (\Throwable $e) {
            $s->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    private function pdf(Source $s, string $path): void
    {
        $text = '';
        try {
            $text = trim((new \Smalot\PdfParser\Parser())->parseFile($path)->getText());
        } catch (\Throwable $e) {
            // fall through to OCR
        }
        if (mb_strlen($text) < 40 && $this->ai->configured()) {
            // Scanned PDF: let Gemini read it visually.
            $out = $this->ai->generate(
                'Transcribe ALL text in this document exactly as written, including prices, phone numbers and addresses. Output plain text only. Do not add anything.',
                ['images' => [['mime' => 'application/pdf', 'data' => base64_encode(file_get_contents($path))]], 'temperature' => 0]
            );
            $text = trim($out['text']);
            $s->meta = ['ocr' => true];
        }
        if ($text === '') {
            $s->update(['status' => 'failed', 'error' => 'No readable text found in this PDF. Paste the details instead.']);
            return;
        }
        $s->update(['text' => mb_substr($text, 0, 40000), 'status' => 'ok']);
    }

    /** A photo is either a document (price list on paper) or a picture for the gallery; we read it once to find out. */
    private function image(Source $s, string $path): void
    {
        $meta = ['is_document' => false, 'alt' => pathinfo($s->label, PATHINFO_FILENAME)];
        if (! $this->ai->configured()) {
            $s->update(['status' => 'partial', 'meta' => $meta, 'error' => 'No AI key: image kept for the gallery but not read.']);
            return;
        }
        try {
            $r = $this->ai->json(
                'Look at this image. Return JSON {"is_document": bool, "text": string, "alt": string}. '.
                'is_document is true if it is mainly a menu, price list, flyer, card, sign or any text-heavy item; then "text" is a faithful transcription of ALL visible text (prices, phone numbers, addresses exactly as shown). '.
                'Otherwise "text" is "". "alt" is a neutral 8-word description of what is visible. Never guess unreadable text.',
                ['images' => [['mime' => $s->mime ?: 'image/jpeg', 'data' => base64_encode(file_get_contents($path))]], 'temperature' => 0]
            );
            $meta = ['is_document' => (bool) ($r['is_document'] ?? false), 'alt' => (string) ($r['alt'] ?? $meta['alt'])];
            $s->update(['status' => 'ok', 'meta' => $meta, 'text' => trim((string) ($r['text'] ?? '')) ?: null]);
        } catch (AiException $e) {
            $s->update(['status' => 'partial', 'meta' => $meta, 'error' => 'Could not read image: '.$e->getMessage()]);
        }
    }
}
