<?php

namespace App\Drive;

use Illuminate\Support\Facades\Process;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use ZipArchive;

/** Reads the words of a document for the search. */
class TextReader
{
    private const MAX_CHARS = 400_000;

    private const MAX_XML = 60_000_000;

    /** Which parts of an office document hold its text. */
    private const OFFICE = [
        'docx' => '#^word/(document|footnotes|header\d*|footer\d*)\.xml$#',
        'xlsx' => '#^xl/(sharedStrings|worksheets/sheet\d+)\.xml$#',
        'pptx' => '#^ppt/(slides|notesSlides)/[^/]+\.xml$#',
        'odt' => '#^content\.xml$#', 'ods' => '#^content\.xml$#', 'odp' => '#^content\.xml$#',
    ];

    public function read(string $path, string $mime, string $name, int $bytes): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $text = match (true) {
            Mime::isText($mime) => (string) file_get_contents($path, length: self::MAX_CHARS * 4),
            $mime === 'application/pdf' => $this->pdf($path, $bytes),
            isset(self::OFFICE[$extension]) => $this->office($path, self::OFFICE[$extension]),
            default => null,
        };

        return $text === null ? null : mb_substr(trim((string) preg_replace('/\s+/u', ' ', str_replace("\0", '', mb_scrub($text)))), 0, self::MAX_CHARS);
    }

    private function pdf(string $path, int $bytes): ?string
    {
        $result = Process::timeout(120)->run([config('almirah.pdftotext'), '-q', '-enc', 'UTF-8', $path, '-']);
        if ($result->successful()) {
            return $result->output();
        }
        if ($bytes > 20_000_000) {
            return null; // the parser in PHP needs many times the size in memory
        }
        $config = new Config;
        $config->setRetainImageContent(false);

        return (new Parser([], $config))->parseFile($path)->getText();
    }

    private function office(string $path, string $parts): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        $text = '';
        $read = 0;
        for ($i = 0; $i < $zip->numFiles && mb_strlen($text) < self::MAX_CHARS; $i++) {
            $entry = $zip->statIndex($i);
            // A tiny file can unpack to gigabytes.
            if (! $entry || ! preg_match($parts, $entry['name']) || ($read += $entry['size']) > self::MAX_XML) {
                continue;
            }
            $xml = (string) $zip->getFromIndex($i, $entry['size']);
            $text .= ' '.html_entity_decode(strip_tags((string) preg_replace('#</(w:p|a:p|text:p|si|c|row)>|<w:(tab|br)/>#', ' ', $xml)), ENT_QUOTES | ENT_XML1);
        }
        $zip->close();

        return $text;
    }
}
