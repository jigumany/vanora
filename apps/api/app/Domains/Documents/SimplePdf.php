<?php

namespace App\Domains\Documents;

final class SimplePdf
{
    /** @param list<string> $lines */
    public function render(string $title, array $lines, string $accentColour = '#1800FF', ?string $logoPath = null): string
    {
        if (preg_match('/^#[0-9A-Fa-f]{6}$/D', $accentColour) !== 1) {
            $accentColour = '#1800FF';
        }
        $red = hexdec(substr($accentColour, 1, 2)) / 255;
        $green = hexdec(substr($accentColour, 3, 2)) / 255;
        $blue = hexdec(substr($accentColour, 5, 2)) / 255;
        $accent = sprintf('%.4F %.4F %.4F', $red, $green, $blue);
        $lines = array_slice($lines, 0, 500);
        $chunks = array_chunk($lines, 48);
        if ($chunks === []) {
            $chunks = [[]];
        }
        $logo = $logoPath !== null ? $this->jpegImage($logoPath, $red, $green, $blue) : null;
        $logoObjectId = $logo === null ? null : 4;
        $pageStartId = $logo === null ? 4 : 5;
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        if ($logo !== null) {
            $objects[$logoObjectId] = '<< /Type /XObject /Subtype /Image /Width '.$logo['width'].' /Height '.$logo['height'].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($logo['data']).">>\nstream\n".$logo['data']."\nendstream";
        }
        $pageReferences = [];
        foreach ($chunks as $index => $chunk) {
            $pageId = $pageStartId + $index * 2;
            $contentId = $pageId + 1;
            $pageReferences[] = $pageId.' 0 R';
            $logoCommand = $logo === null ? '' : "q\n126 0 0 46 50 744 cm\n/Im1 Do\nQ\n";
            $titleX = $logo === null ? 50 : 195;
            $xObjects = $logo === null ? '' : ' /XObject << /Im1 '.$logoObjectId.' 0 R >>';
            $content = "q\n$accent rg\n0 742 612 50 re f\nQ\n".$logoCommand."1 1 1 rg\nBT\n/F1 17 Tf\n$titleX 760 Td\n(".$this->escape($title).") Tj\n0 -30 Td\n0 0 0 rg\n/F1 9 Tf\n";
            foreach ($chunk as $line) {
                $content .= '('.$this->escape($line).") Tj\n0 -14 Td\n";
            }
            $content .= "ET\nBT\n/F1 8 Tf\n50 28 Td\n(Vanora customer document  |  Page ".($index + 1).") Tj\nET";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >>'.$xObjects.' >> /Contents '.$contentId.' 0 R >>';
            $objects[$contentId] = '<< /Length '.strlen($content).">>\nstream\n".$content."\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageReferences).'] /Count '.count($pageReferences).' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";

        return $pdf;
    }

    /** @return array{data: string, width: int, height: int}|null */
    private function jpegImage(string $path, float $red, float $green, float $blue): ?array
    {
        if (! is_file($path) || ! function_exists('imagecreatefrompng') || ! function_exists('imagejpeg')) {
            return null;
        }

        $source = @imagecreatefrompng($path);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, true);
        $background = imagecolorallocate($canvas, (int) round($red * 255), (int) round($green * 255), (int) round($blue * 255));
        imagefill($canvas, 0, 0, $background);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        ob_start();
        $encoded = imagejpeg($canvas, null, 90);
        $data = ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        return $encoded && is_string($data) ? ['data' => $data, 'width' => $width, 'height' => $height] : null;
    }

    private function escape(string $value): string
    {
        $value = str_replace('£', 'GBP ', $value);
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $value = is_string($ascii) ? $ascii : '';
        $value = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
    }
}
