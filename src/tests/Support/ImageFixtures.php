<?php

namespace Tests\Support;

/** Raw image bytes for upload tests. */
class ImageFixtures
{
    /** Transparent background, one frame. */
    public static function stillGif(int $size = 10): string
    {
        $image = imagecreate($size, $size);
        imagecolortransparent($image, imagecolorallocate($image, 255, 0, 255));
        imagefilledrectangle($image, 5, 5, 8, 8, imagecolorallocate($image, 0, 200, 0));

        return self::capture(fn () => imagegif($image));
    }

    /** The still GIF with its frame repeated. */
    public static function animatedGif(int $frames = 3): string
    {
        $still = self::stillGif();
        $start = 13 + 3 * 2 ** ((ord($still[10]) & 0x07) + 1);
        $frame = substr($still, $start, -1);

        return substr($still, 0, $start).str_repeat($frame, $frames)."\x3B";
    }

    public static function transparentWebp(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        return self::capture(fn () => imagewebp($image));
    }

    /** Two frames. GD can read its size but not its pixels. */
    public static function animatedWebp(int $size = 10): string
    {
        $dimensions = str_repeat(substr(pack('V', $size - 1), 0, 3), 2);
        $still = substr(self::transparentWebp($size, $size), 12);
        $frame = str_repeat("\0", 6).$dimensions."\x64\0\0\0".$still;
        $body = 'WEBP'
            .self::webpChunk('VP8X', "\x02\0\0\0".$dimensions)
            .self::webpChunk('ANIM', str_repeat("\0", 6))
            .str_repeat(self::webpChunk('ANMF', $frame), 2);

        return 'RIFF'.pack('V', strlen($body)).$body;
    }

    /** A valid 8x8 AVIF, made with avifenc because this GD can't write one. */
    public static function avif(): string
    {
        return base64_decode('AAAAIGZ0eXBhdmlmAAAAAGF2aWZtaWYxbWlhZk1BMUEAAADrbWV0YQAAAAAAAAAhaGRscgAAAAAAAAAAcGljdAAAAAAAAAAAAAAAAAAAAAAOcGl0bQAAAAAAAQAAAB5pbG9jAAAAAEQAAAEAAQAAAAEAAAETAAAAJQAAAChpaW5mAAAAAAABAAAAGmluZmUCAAAAAAEAAGF2MDFDb2xvcgAAAABqaXBycAAAAEtpcGNvAAAAFGlzcGUAAAAAAAAACAAAAAgAAAAQcGl4aQAAAAADCAgIAAAADGF2MUOBIAAAAAAAE2NvbHJuY2x4AAEAAgAGgAAAABdpcG1hAAAAAAAAAAEAAQQBAoMEAAAALW1kYXQSAAoIOAi/aQECBpAyFxxCYuTpppphYAAAkDWOPH7KNns3HF1c');
    }

    private static function webpChunk(string $type, string $data): string
    {
        return $type.pack('V', strlen($data)).$data.(strlen($data) % 2 ? "\0" : '');
    }

    /** A JPEG whose EXIF says to rotate it 90 degrees, like a portrait phone photo. */
    public static function sidewaysJpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $jpeg = self::capture(fn () => imagejpeg($image));
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /**
     * A valid transparent PNG built row by row, so huge sizes cost almost no memory.
     */
    public static function blankPng(int $width, int $height): string
    {
        $deflate = deflate_init(ZLIB_ENCODING_DEFLATE);
        $row = str_repeat("\0", 1 + $width * 4);
        $data = '';

        for ($y = 0; $y < $height; $y++) {
            $data .= deflate_add($deflate, $row, ZLIB_NO_FLUSH);
        }

        $data .= deflate_add($deflate, '', ZLIB_FINISH);

        return "\x89PNG\r\n\x1A\n"
            .self::pngChunk('IHDR', pack('NNC5', $width, $height, 8, 6, 0, 0, 0))
            .self::pngChunk('IDAT', $data)
            .self::pngChunk('IEND', '');
    }

    /** Only a PNG header: enough for the size to be read, impossible to decode. */
    public static function pngHeader(int $width, int $height): string
    {
        return "\x89PNG\r\n\x1A\n".self::pngChunk('IHDR', pack('NNC5', $width, $height, 8, 6, 0, 0, 0));
    }

    private static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    private static function capture(callable $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }
}
