<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Length of an MP4 / MOV / 3GP video (the formats phone cameras record), read
 * from its "mvhd" header, so the 10-second limit is enforced on the server and
 * not only by the phone. No ffmpeg needed.
 */
final class VideoDuration
{
    /** Milliseconds, or null when the file is not a readable MP4/MOV/3GP. */
    public static function milliseconds(string $path): ?int
    {
        $f = @fopen($path, 'rb');
        if (! $f) {
            return null;
        }

        try {
            $size = filesize($path) ?: 0;
            $moov = self::findBox($f, 0, $size, 'moov');
            if ($moov === null) {
                return null;
            }
            $mvhd = self::findBox($f, $moov[0], $moov[1], 'mvhd');
            if ($mvhd === null) {
                return null;
            }

            fseek($f, $mvhd[0]);
            $version = ord((string) fread($f, 1));
            fread($f, 3);                                   // flags
            if ($version === 1) {
                fread($f, 16);                              // creation + modification (64-bit each)
                $timescale = unpack('N', (string) fread($f, 4))[1] ?? 0;
                $hi = unpack('N', (string) fread($f, 4))[1] ?? 0;
                $lo = unpack('N', (string) fread($f, 4))[1] ?? 0;
                $duration = $hi * 4294967296 + $lo;
            } else {
                fread($f, 8);                               // creation + modification (32-bit each)
                $timescale = unpack('N', (string) fread($f, 4))[1] ?? 0;
                $duration = unpack('N', (string) fread($f, 4))[1] ?? 0;
            }

            return $timescale > 0 ? (int) round($duration * 1000 / $timescale) : null;
        } finally {
            fclose($f);
        }
    }

    /**
     * Walks the boxes between $start and $end and returns [content start, content end]
     * of the first box of $type.
     *
     * @param resource $f
     * @return array{0: int, 1: int}|null
     */
    private static function findBox($f, int $start, int $end, string $type): ?array
    {
        $pos = $start;
        while ($pos + 8 <= $end) {
            fseek($f, $pos);
            $header = fread($f, 8);
            if (strlen((string) $header) < 8) {
                return null;
            }
            $boxSize = unpack('N', substr($header, 0, 4))[1];
            $boxType = substr($header, 4, 4);
            $headerLen = 8;
            if ($boxSize === 1) {                           // 64-bit size follows
                $ext = (string) fread($f, 8);
                $boxSize = (unpack('N', substr($ext, 0, 4))[1] * 4294967296) + unpack('N', substr($ext, 4, 4))[1];
                $headerLen = 16;
            } elseif ($boxSize === 0) {                     // runs to the end of the file
                $boxSize = $end - $pos;
            }
            if ($boxSize < $headerLen) {
                return null;
            }
            if ($boxType === $type) {
                return [$pos + $headerLen, $pos + $boxSize];
            }
            $pos += $boxSize;
        }

        return null;
    }
}
