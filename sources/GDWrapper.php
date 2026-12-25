<?php

namespace AJUR\Wrappers;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Class GDWrapper
 *
 * @package "ajur-media/php_gdwrapper"
 */
class GDWrapper implements GDWrapperInterface
{
    /**
     * @var int 1..100
     */
    public static int $default_jpeg_quality = 92;

    /**
     * @var int 1..100
     */
    public static int $default_webp_quality = 80;

    /**
     * @var int 0 is no compression
     */
    public static int $default_png_quality = 0;

    /**
     * @var LoggerInterface|null $logger
     */
    public static $logger = null;

    public static function init(array $options = [], ?LoggerInterface $logger = null): void
    {
        self::$default_jpeg_quality = self::normalizeQuality(
            $options['JPEG_COMPRESSION_QUALITY'] ?? null,
            self::DEFAULT_JPEG_QUALITY,
            0,
            100
        );

        self::$default_webp_quality = self::normalizeQuality(
            $options['WEBP_COMPRESSION_QUALITY'] ?? null,
            self::DEFAULT_WEBP_QUALITY,
            0,
            100
        );

        self::$default_png_quality = self::normalizeQuality(
            $options['PNG_COMPRESSION_QUALITY'] ?? null,
            self::DEFAULT_PNG_QUALITY,
            0,
            9
        );

        self::$logger = $logger ?? new NullLogger();
    }

    /**
     * Возвращает логгер; если не задан - NullLogger.
     */
    protected static function logger(): LoggerInterface
    {
        if (!self::$logger instanceof LoggerInterface) {
            self::$logger = new NullLogger();
        }

        return self::$logger;
    }

    public static function cropImage(string $fn_source, string $fn_target, array $xy_source, array $wh_dest, array $wh_source, $quality = null): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $target = new GDImageInfo($fn_target);

        $xy = self::parseIntPair($xy_source);
        $dest = self::parseIntPair($wh_dest);
        $src_wh = self::parseIntPair($wh_source);

        if ($xy === null || $dest === null || $src_wh === null) {
            $source->setError("cropImage params xy_source, wh_dest and wh_source must be [int, int] arrays");
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        if ($dest[0] < 1 || $dest[1] < 1 || $src_wh[0] < 1 || $src_wh[1] < 1) {
            $source->setError("cropImage dimensions must be positive");
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        if ($xy[0] < 0 || $xy[1] < 0) {
            $source->setError("cropImage coordinates must be non-negative");
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        if ($xy[0] + $src_wh[0] > $source->width || $xy[1] + $src_wh[1] > $source->height) {
            $source->valid = false;
            $source->setError("cropImage area exceeds source image dimensions {$source->width}x{$source->height}");
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            $source->destroyImage();
            return $source;
        }

        $target->data = imagecreatetruecolor($dest[0], $dest[1]);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, true);
            imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 0, 0, 0, 127));
        }

        imagecopyresampled(
            $target->data,
            $source->data,
            0, 0,
            $xy[0], $xy[1],
            $dest[0], $dest[1],
            $src_wh[0], $src_wh[1]);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, false);
            imagesavealpha($target->data, true);
        }

        $target->setCompressionQuality($quality);
        $target->store();

        $source->destroyImage();
        $target->destroyImage();

        return $target;
    }


    public static function imageFillColor(string $fn_target, int $width, int $height, array $color, $quality = null): GDImageInfo
    {
        $target = new GDImageInfo($fn_target);

        if (!array_is_list($color) || count($color) < 1 || count($color) > 4) {
            $target->setError("imageFillColor color must be a list of 1 to 4 integer values");
            self::logger()->error($target->error_message, [ 'filename' => $fn_target ]);
            return $target;
        }

        $parsed_color = [];
        foreach ($color as $value) {
            $int_value = self::parseInt($value);
            if ($int_value === null) {
                $target->setError("imageFillColor color values must be integers");
                self::logger()->error($target->error_message, [ 'filename' => $fn_target ]);
                return $target;
            }
            $parsed_color[] = $int_value;
        }

        while (count($parsed_color) < 3) {
            $parsed_color[] = 0;
        }
        if (count($parsed_color) < 4) {
            $parsed_color[] = 0; // alpha
        }

        [$red, $green, $blue, $alpha] = $parsed_color;

        $red = max(0, min(255, $red));
        $green = max(0, min(255, $green));
        $blue = max(0, min(255, $blue));
        $alpha = max(0, min(127, $alpha));

        $width = max(1, $width);
        $height = max(1, $height);

        $target->data = imagecreatetruecolor($width, $height);

        if (strtolower($target->extension) === 'png') {
            imagesavealpha($target->data, true);
        }

        $color
            = $alpha == 0
            ? imagecolorallocate($target->data, $red, $green, $blue)
            : imagecolorallocatealpha($target->data, $red, $green, $blue, $alpha);

        imagefill($target->data, 0, 0, $color);

        $target->setCompressionQuality($quality);
        $target->store();
        $target->destroyImage();

        return $target;
    }

    public static function resizeImageAspect(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $target = new GDImageInfo($fn_target);

        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $maxwidth = max(1, $maxwidth);
        $maxheight = max(1, $maxheight);

        $new_size = self::getNewSizes($source->width, $source->height, $maxwidth, $maxheight);

        $target->data = imagecreatetruecolor($new_size['width'], $new_size['height']);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, true);
            imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 0, 0, 0, 127));
        }

        imagecopyresampled($target->data, $source->getImageData(), 0, 0, 0, 0, $new_size['width'], $new_size['height'], $source->width, $source->height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, false);
            imagesavealpha($target->data, true);
        }

        $target->setCompressionQuality($image_quality);
        $target->store();

        $source->destroyImage();
        $target->destroyImage();

        return $target;
    }

    public static function resizePictureAspect(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $target = new GDImageInfo($fn_target);

        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $maxwidth = max(1, $maxwidth);

        // horizontal image
        if ($source->width > $maxwidth) {
            $new_width = $maxwidth;
            $new_height = max(1, (int)round(((float)$maxwidth / (float)$source->width) * $source->height));
        } else {
            $new_width = $source->width;
            $new_height = $source->height;
        }

        $target->data = imagecreatetruecolor($new_width, $new_height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, true);
            imagealphablending($source->data, true);
            imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 0, 0, 0, 127));
        }

        imagecopyresampled($target->data, $source->data, 0, 0, 0, 0, $new_width, $new_height, $source->width, $source->height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, false);
            imagecolortransparent($target->data, imagecolorat($target->data, 0, 0));
            imagesavealpha($target->data, true);
        }

        $target->store($image_quality);

        $target->destroyImage();
        $source->destroyImage();

        return $target;
    }

    public static function verticalImage(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $target = new GDImageInfo($fn_target);

        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $maxheight = max(1, $maxheight);

        $new_height = $maxheight;
        $new_width = max(1, (int)round(((float)$maxheight / (float)$source->height) * $source->width));

        $target->data = imagecreatetruecolor($new_width, $new_height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, true);
            imagealphablending($source->data, true);
            imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 0, 0, 0, 127));
        }

        imagecopyresampled($target->data, $source->data, 0, 0, 0, 0, $new_width, $new_height, $source->width, $source->height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, false);
            imagecolortransparent($target->data, imagecolorat($target->data, 0, 0));
            imagesavealpha($target->data, true);
        }

        $target->setCompressionQuality($image_quality);
        $target->store();

        $source->destroyImage();
        $target->destroyImage();

        return $target;
    }

    public static function getFixedPicture(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, ?int $image_quality = null): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $target = new GDImageInfo($fn_target);

        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $maxwidth = max(1, $maxwidth);
        $maxheight = max(1, $maxheight);

        if ($source->width > $source->height) {
            // горизонтальная
            $k = $source->height / $maxheight;
            $miny = $maxheight;
            $minx = $source->width / $k;
            if ($minx < $maxwidth) {
                $minx = $maxwidth;
                $miny = $maxwidth * $source->height / $source->width;
            }
        } else {
            // вертикальная
            $k = $source->width / $maxwidth;
            $minx = $maxwidth;
            $miny = $source->height / $k;
            if ($miny < $maxheight) {
                $minx = $maxheight * $source->width / $source->height;
                $miny = $maxheight;
            }
        }

        $minx = max(1, (int)round($minx));
        $miny = max(1, (int)round($miny));

        // Resize
        $target->data = imagecreatetruecolor($minx, $miny);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, true);
            imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 255, 255, 255, 127));
        }

        imagecopyresampled($target->data, $source->data, 0, 0, 0, 0, $minx, $miny, $source->width, $source->height);

        if (self::hasAlpha($source)) {
            imagealphablending($target->data, false);
            imagesavealpha($target->data, true);
        }

        $im_res = $target->data;
        $target->data = imagecreatetruecolor($maxwidth, $maxheight);

        // вырезаем из получившегося куска нужный размер
        if ($minx == $maxwidth) {
            // по горизонтали ок, центруем вертикаль и режем
            $start = (int)ceil(($miny - $maxheight) / 2);
            if (self::hasAlpha($source)) {
                imagealphablending($target->data, true);
                imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 255, 255, 255, 127));
            }

            imagecopy($target->data, $im_res, 0, 0, 0, max(0, $start), $maxwidth, $maxheight);

            if (self::hasAlpha($source)) {
                imagealphablending($target->data, false);
                imagesavealpha($target->data, true);
            }
        }

        if ($miny == $maxheight) {
            $start = (int)ceil(($minx - $maxwidth) / 2);
            if (self::hasAlpha($source)) {
                imagealphablending($target->data, true);
                imagefill($target->data, 0, 0, imagecolorallocatealpha($target->data, 255, 255, 255, 127));
            }

            imagecopy($target->data, $im_res, 0, 0, max(0, $start), 0, $maxwidth, $maxheight);

            if (self::hasAlpha($source)) {
                imagealphablending($target->data, false);
                imagesavealpha($target->data, true);
            }
        }

        $target->setCompressionQuality($image_quality);
        $target->store();

        $source->destroyImage();
        $target->destroyImage();
        imagedestroy($im_res);

        return $target;
    }

    public static function addWaterMark(string $fn_source, array $params, int $pos_index, $quality = null, string $fn_target = ''): GDImageInfo
    {
        $positions = [
            1 => "left-top",
            2 => "right-top",
            3 => "right-bottom",
            4 => "left-bottom"
        ];

        if (!array_key_exists($pos_index, $positions)) {
            $invalid = new GDImageInfo();
            $invalid->setError("Invalid watermark position {$pos_index}");
            self::logger()->error($invalid->error_message, [ 'position' => $pos_index ]);
            return $invalid;
        }

        $source = new GDImageInfo($fn_source);
        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        if (!array_key_exists('watermark', $params) || !array_key_exists('margin', $params)) {
            $source->valid = false;
            $source->setError("Watermark params 'watermark' and 'margin' are required");
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            $source->destroyImage();
            return $source;
        }

        $watermark = new GDImageInfo($params['watermark']);
        $watermark->load();

        if ($watermark->valid === false) {
            self::logger()->error($watermark->error_message, [ 'filename' => $params['watermark'] ]);
            $source->valid = false;
            $source->setError($watermark->error_message);
            $source->destroyImage();
            return $source;
        }

        if (!empty($fn_target)) {
            $target = new GDImageInfo($fn_target);
            self::transferImageData($source, $target);
        } else {
            $target = $source;
        }

        $margin = (int)$params['margin'];
        switch ($pos_index) {
            case self::WM_POSITION_LEFT_TOP: {
                $ns_x = $margin;
                $ns_y = $margin;
                break;
            }
            case self::WM_POSITION_RIGHT_TOP: {
                $ns_x = $source->width - $margin - $watermark->width;
                $ns_y = $margin;
                break;
            }
            case self::WM_POSITION_RIGHT_BOTTOM: {
                $ns_x = $source->width - $margin - $watermark->width;
                $ns_y = $source->height - $margin - $watermark->height;
                break;
            }
            case self::WM_POSITION_LEFT_BOTTOM: {
                $ns_x = $margin;
                $ns_y = $source->height - $margin - $watermark->height;
                break;
            }
            default: {
                $ns_x = $margin;
                $ns_y = $margin;
            }
        }

        imagealphablending($target->data, true);
        imagealphablending($watermark->data, true);
        imagecopy($target->data, $watermark->data, $ns_x, $ns_y, 0, 0, $watermark->width, $watermark->height);

        $watermark->destroyImage();

        $target->setCompressionQuality($quality);
        $target->store();

        $target->destroyImage();
        $source->destroyImage();

        return $target;
    }

    public static function flip(string $fn_source, int $mode, $quality = null, string $fn_target = ''): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $same_file = empty($fn_target);
        if ($same_file) {
            $target = $source;
        } else {
            $target = new GDImageInfo($fn_target);
            self::transferImageData($source, $target);
        }

        if (!imageflip($target->data, $mode)) {
            $target->valid = false;
            $target->setError("Can't flip image {$fn_source}");
            self::logger()->error($target->error_message, [ 'filename' => $fn_source ]);
            $target->destroyImage();
            $source->destroyImage();
            return $target;
        }

        $target->setCompressionQuality($quality);
        $target->store();

        $target->destroyImage();
        $source->destroyImage();

        return $target;
    }

    public static function rotate2(string $fn_source, string $roll_direction = "", $quality = null, string $fn_target = ''): GDImageInfo
    {
        return self::rotate($fn_source, $roll_direction, $quality, $fn_target);
    }

    public static function rotate(string $fn_source, $roll_direction = "", $quality = null, string $fn_target = ''): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        $same_file = empty($fn_target);
        if ($same_file) {
            $target = $source;
        } else {
            $target = new GDImageInfo($fn_target);
            self::transferImageData($source, $target);
        }

        $degrees = 0;
        if ($roll_direction == "left") {
            $degrees = 90;
        } elseif ($roll_direction == "right") {
            $degrees = 270;
        } elseif (is_numeric($roll_direction)) {
            $degrees = (int)$roll_direction;
        }

        if ($degrees % 360 != 0) { // остаток от деления по модулю
            $background = self::hasAlpha($source)
                ? imagecolorallocatealpha($source->data, 0, 0, 0, 127)
                : 0;
            $rotated = imagerotate($source->data, $degrees, $background);
            if ($rotated === false) {
                $target->valid = false;
                $target->setError("Can't rotate image {$fn_source}");
                self::logger()->error($target->error_message, [ 'filename' => $fn_source ]);
                $target->destroyImage();
                $source->destroyImage();
                return $target;
            }
            imagealphablending($rotated, false);
            imagesavealpha($rotated, true);
            $target->data = $rotated;
        }

        $target->setCompressionQuality($quality);
        $target->store();

        $target->destroyImage();
        $source->destroyImage();

        return $target;
    }

    public static function applyImageFilter(string $fn_source, int $filter, ...$args): GDImageInfo
    {
        $source = new GDImageInfo($fn_source);
        $source->load();

        if ($source->valid === false) {
            self::logger()->error($source->error_message, [ 'filename' => $fn_source ]);
            return $source;
        }

        imagefilter($source->data, $filter, ...$args);

        return $source;
    }

    /**
     *
     * @param $value
     * @param $min
     * @param $max
     *
     * @return mixed
     */
    public static function toRange($value, $min, $max)
    {
        return max($min, min($value, $max));
    }

    /**
     *
     * @param $value
     * @param $min
     * @param $max
     * @return mixed
     */
    public static function toRangeMin($value, $min, $max)
    {
        return min($min, max($value, $max));
    }

    /**
     * @param $width
     * @param $height
     * @param $max_width
     * @param $max_height
     * @return array
     */
    private static function getNewSizes($width, $height, $max_width, $max_height): array
    {
        if ($width > $height) {
            // горизонтальная
            if ($max_width < $width) {
                $new_width = $max_width;
                $new_height = max(1, (int)ceil($height * $max_width / $width));
            } else {
                $new_height = $height;
                $new_width = $width;
            }
        } else {
            // вертикальная
            if ($max_height < $height) {
                $new_height = $max_height;
                $new_width = max(1, (int)ceil($width * $max_height / $height));
            } else {
                $new_height = $height;
                $new_width = $width;
            }
        }

        return [
            'width'     =>  max(1, (int)$new_width),
            'height'    =>  max(1, (int)$new_height)
        ];
    }

    private static function parseInt($value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && floor($value) == $value) {
            return (int)$value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int)trim($value);
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private static function parseIntPair(array $pair): ?array
    {
        if (!array_key_exists(0, $pair) || !array_key_exists(1, $pair)) {
            return null;
        }

        $first = self::parseInt($pair[0]);
        $second = self::parseInt($pair[1]);

        if ($first === null || $second === null) {
            return null;
        }

        return [ $first, $second ];
    }

    private static function hasAlpha(GDImageInfo $image): bool
    {
        return in_array($image->type, [ IMAGETYPE_GIF, IMAGETYPE_PNG ], true)
            || in_array(strtolower($image->extension), [ 'gif', 'png' ], true);
    }

    private static function transferImageData(GDImageInfo $source, GDImageInfo $target): void
    {
        $width = imagesx($source->data);
        $height = imagesy($source->data);
        $image = imagecreatetruecolor($width, $height);

        if (self::hasAlpha($source)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        imagecopy($image, $source->data, 0, 0, 0, 0, $width, $height);
        $target->data = $image;
    }

    private static function normalizeQuality($value, int $default, int $min, int $max): int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return (int)self::toRange($default, $min, $max);
        }

        return (int)self::toRange((int)$value, $min, $max);
    }

}
