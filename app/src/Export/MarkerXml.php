<?php

declare(strict_types=1);

namespace Belprise\Export;

use Belprise\Timecode;

/**
 * Comments as sequence markers in a Final Cut Pro 7 XML file (xmeml), the
 * form Premiere Pro reads with File > Import (§5.6). Premiere does not read
 * markers from an EDL.
 *
 * The sequence has the version's frame rate, size, duration and start
 * timecode, one black clip ("Slug") spanning it on V1, and one marker per
 * comment. Premiere cannot add markers to an open sequence: with Markers >
 * "Copy Paste Includes Sequence Markers", copying the black clip into the
 * editor's sequence carries the markers along. Marker positions are
 * frames from the start of the sequence; an instant has out = -1. The status
 * is written in the text, colours being unreliable across Premiere versions.
 */
final class MarkerXml
{
    public const STATUS = ['todo' => 'À faire', 'done' => 'Fait', 'refused' => 'Refusé'];
    public const CLIP = 'belprise — révisions';
    private const MAX_NAME = 120;
    private const MAX_COMMENT = 2000;

    /**
     * @param array{fpsNum: int, fpsDen: int, dropFrame: bool, startFrame: int, durationFrames: int|null, width: int|null, height: int|null} $format
     * @param list<array{frameIn: int, frameOut: int|null, author: string, text: string, status: string}> $markers
     */
    public static function build(string $title, array $format, array $markers): string
    {
        $num = $format['fpsNum'];
        $den = $format['fpsDen'];
        $dropFrame = $format['dropFrame'] && Timecode::supportsDropFrame($num, $den);
        $rate = "<rate>\n%s<timebase>" . Timecode::nominalFps($num, $den) . "</timebase>\n%s<ntsc>"
            . ($den === 1001 ? 'TRUE' : 'FALSE') . "</ntsc>\n%s</rate>";
        $rateAt = static fn (string $indent): string => sprintf($rate, $indent . "\t", $indent . "\t", $indent);

        $end = 1;
        foreach ($markers as $marker) {
            $end = max($end, ($marker['frameOut'] ?? $marker['frameIn']) + 1);
        }
        $duration = max($format['durationFrames'] ?? 0, $end);

        $x = [];
        $x[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $x[] = '<!DOCTYPE xmeml>';
        $x[] = '<xmeml version="4">';
        $x[] = "\t<sequence id=\"sequence-1\">";
        $x[] = "\t\t<name>" . self::text($title, self::MAX_NAME, true) . '</name>';
        $x[] = "\t\t<duration>" . $duration . '</duration>';
        $x[] = "\t\t" . $rateAt("\t\t");
        $x[] = "\t\t<timecode>";
        $x[] = "\t\t\t" . $rateAt("\t\t\t");
        $x[] = "\t\t\t<string>" . Timecode::fromFrames($format['startFrame'], $num, $den, $dropFrame) . '</string>';
        $x[] = "\t\t\t<frame>" . $format['startFrame'] . '</frame>';
        $x[] = "\t\t\t<displayformat>" . ($dropFrame ? 'DF' : 'NDF') . '</displayformat>';
        $x[] = "\t\t</timecode>";
        $x[] = "\t\t<media>";
        $x[] = "\t\t\t<video>";
        $x[] = "\t\t\t\t<format>";
        $x[] = "\t\t\t\t\t<samplecharacteristics>";
        $x[] = "\t\t\t\t\t\t" . $rateAt("\t\t\t\t\t\t");
        if ($format['width'] !== null && $format['height'] !== null) {
            $x[] = "\t\t\t\t\t\t<width>" . $format['width'] . '</width>';
            $x[] = "\t\t\t\t\t\t<height>" . $format['height'] . '</height>';
        }
        $x[] = "\t\t\t\t\t\t<pixelaspectratio>square</pixelaspectratio>";
        $x[] = "\t\t\t\t\t</samplecharacteristics>";
        $x[] = "\t\t\t\t</format>";
        $x[] = "\t\t\t\t<track>";
        $x[] = "\t\t\t\t\t<generatoritem id=\"belprise-revisions\">";
        $x[] = "\t\t\t\t\t\t<name>" . self::CLIP . '</name>';
        $x[] = "\t\t\t\t\t\t<duration>" . $duration . '</duration>';
        $x[] = "\t\t\t\t\t\t" . $rateAt("\t\t\t\t\t\t");
        $x[] = "\t\t\t\t\t\t<start>0</start>";
        $x[] = "\t\t\t\t\t\t<end>" . $duration . '</end>';
        $x[] = "\t\t\t\t\t\t<in>0</in>";
        $x[] = "\t\t\t\t\t\t<out>" . $duration . '</out>';
        $x[] = "\t\t\t\t\t\t<enabled>TRUE</enabled>";
        $x[] = "\t\t\t\t\t\t<anamorphic>FALSE</anamorphic>";
        $x[] = "\t\t\t\t\t\t<alphatype>black</alphatype>";
        $x[] = "\t\t\t\t\t\t<effect>";
        $x[] = "\t\t\t\t\t\t\t<name>Slug</name>";
        $x[] = "\t\t\t\t\t\t\t<effectid>Slug</effectid>";
        $x[] = "\t\t\t\t\t\t\t<effectcategory>Matte</effectcategory>";
        $x[] = "\t\t\t\t\t\t\t<effecttype>generator</effecttype>";
        $x[] = "\t\t\t\t\t\t\t<mediatype>video</mediatype>";
        $x[] = "\t\t\t\t\t\t</effect>";
        $x[] = "\t\t\t\t\t</generatoritem>";
        $x[] = "\t\t\t\t</track>";
        $x[] = "\t\t\t</video>";
        $x[] = "\t\t\t<audio>";
        $x[] = "\t\t\t\t<track/>";
        $x[] = "\t\t\t</audio>";
        $x[] = "\t\t</media>";
        foreach ($markers as $marker) {
            $status = self::STATUS[$marker['status']] ?? self::STATUS['todo'];
            $label = '[' . $status . '] ' . $marker['author'] . ' : ' . $marker['text'];
            $out = $marker['frameOut'] === null ? -1 : max($marker['frameIn'] + 1, $marker['frameOut']);
            $x[] = "\t\t<marker>";
            $x[] = "\t\t\t<name>" . self::text($label, self::MAX_NAME, true) . '</name>';
            $x[] = "\t\t\t<comment>" . self::text($label, self::MAX_COMMENT, false) . '</comment>';
            $x[] = "\t\t\t<in>" . $marker['frameIn'] . '</in>';
            $x[] = "\t\t\t<out>" . $out . '</out>';
            $x[] = "\t\t</marker>";
        }
        $x[] = "\t</sequence>";
        $x[] = '</xmeml>';

        return implode("\n", $x) . "\n";
    }

    /** "{n°}_{titre}_V{x}_marqueurs.xml" (§5.6). */
    public static function fileName(int $videoNumber, string $title, int $version): string
    {
        return substr(MarkerEdl::fileName($videoNumber, $title, $version), 0, -4) . '.xml';
    }

    /** Escaped XML text without control characters; one line for a name. */
    private static function text(string $text, int $max, bool $oneLine): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        $text = $oneLine
            ? preg_replace('/\s+/u', ' ', $text) ?? ''
            : preg_replace('/[ \t]+/u', ' ', $text) ?? '';
        $text = trim($text);
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
