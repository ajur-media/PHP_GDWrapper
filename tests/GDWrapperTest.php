<?php

declare(strict_types=1);

namespace AJUR\Wrappers\Tests;

use AJUR\Wrappers\GDImageInfo;
use AJUR\Wrappers\GDWrapper;
use AJUR\Wrappers\GDWrapperInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class GDWrapperTest extends TestCase
{
    private static string $dir;
    private static string $jpeg;
    private static string $png;
    private static string $webp;
    private static string $watermark;
    private static string $transparentPng;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/gdwrapper_tests_' . uniqid('', true);
        mkdir(self::$dir, 0777, true);

        self::$jpeg = self::$dir . '/source.jpg';
        self::$png = self::$dir . '/source.png';
        self::$webp = self::$dir . '/source.webp';
        self::$watermark = self::$dir . '/watermark.png';
        self::$transparentPng = self::$dir . '/transparent.png';

        self::createImage(self::$jpeg, 400, 300, 'jpeg');
        self::createImage(self::$png, 400, 300, 'png');
        self::createImage(self::$webp, 400, 300, 'webp');
        self::createImage(self::$watermark, 40, 40, 'png');
        self::createTransparentPng(self::$transparentPng, 40, 40);
    }

    private static function createTransparentPng(string $filename, int $width, int $height): void
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 10, 10, 29, 29, imagecolorallocatealpha($image, 255, 0, 0, 0));
        imagepng($image, $filename);
        imagedestroy($image);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir(self::$dir);
    }

    private static function createImage(string $filename, int $width, int $height, string $format): void
    {
        $image = imagecreatetruecolor($width, $height);
        $background = imagecolorallocate($image, 10, 120, 200);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $background);

        switch ($format) {
            case 'png':
                imagepng($image, $filename);
                break;
            case 'webp':
                imagewebp($image, $filename, 90);
                break;
            default:
                imagejpeg($image, $filename, 90);
        }

        imagedestroy($image);
    }

    protected function setUp(): void
    {
        GDWrapper::init();
    }

    public function testInitDefaults(): void
    {
        GDWrapper::init();

        self::assertSame(92, GDWrapper::$default_jpeg_quality);
        self::assertSame(80, GDWrapper::$default_webp_quality);
        self::assertSame(0, GDWrapper::$default_png_quality);
        self::assertInstanceOf(NullLogger::class, GDWrapper::$logger);
    }

    public function testInitPartialOptionsPreserveDefaults(): void
    {
        GDWrapper::init([ 'JPEG_COMPRESSION_QUALITY' => 70 ]);

        self::assertSame(70, GDWrapper::$default_jpeg_quality);
        self::assertSame(80, GDWrapper::$default_webp_quality);
        self::assertSame(0, GDWrapper::$default_png_quality);
    }

    public function testInitClampsOptions(): void
    {
        GDWrapper::init([
            'JPEG_COMPRESSION_QUALITY' => 500,
            'WEBP_COMPRESSION_QUALITY' => -10,
            'PNG_COMPRESSION_QUALITY' => 20,
        ]);

        self::assertSame(100, GDWrapper::$default_jpeg_quality);
        self::assertSame(0, GDWrapper::$default_webp_quality);
        self::assertSame(9, GDWrapper::$default_png_quality);
    }

    public function testWorksWithoutInitAndWithNullLogger(): void
    {
        GDWrapper::$logger = null;

        $result = GDWrapper::resizeImageAspect(self::$dir . '/missing.jpg', self::$dir . '/out.jpg', 100, 100);

        self::assertTrue($result->isError());
        self::assertStringContainsString('is not a file', $result->getError());
    }

    public function testResizeImageAspect(): void
    {
        $target = self::$dir . '/resize_image_aspect.jpg';
        $result = GDWrapper::resizeImageAspect(self::$jpeg, $target, 200, 200, 75);

        self::assertTrue($result->isValid());
        self::assertSame(200, $result->width);
        self::assertSame(150, $result->height);
        self::assertSame(75, $result->quality);
        self::assertFileExists($target);
    }

    public function testResizeImageAspectPngPreservesAlpha(): void
    {
        $target = self::$dir . '/resize_image_aspect.png';
        $result = GDWrapper::resizeImageAspect(self::$png, $target, 200, 200);

        self::assertTrue($result->isValid());
        self::assertSame(200, $result->width);
        self::assertSame(150, $result->height);
    }

    public function testResizePictureAspect(): void
    {
        $target = self::$dir . '/resize_picture_aspect.jpg';
        $result = GDWrapper::resizePictureAspect(self::$jpeg, $target, 200, 500, 40);

        self::assertTrue($result->isValid());
        self::assertSame(200, $result->width);
        self::assertSame(150, $result->height);
        self::assertSame(40, $result->quality);
    }

    public function testVerticalImage(): void
    {
        $target = self::$dir . '/vertical.jpg';
        $result = GDWrapper::verticalImage(self::$jpeg, $target, 300, 150, 80);

        self::assertTrue($result->isValid());
        self::assertSame(200, $result->width);
        self::assertSame(150, $result->height);
    }

    public function testGetFixedPicture(): void
    {
        $target = self::$dir . '/fixed.jpg';
        $result = GDWrapper::getFixedPicture(self::$jpeg, $target, 100, 100, 90);

        self::assertTrue($result->isValid());
        self::assertSame(100, $result->width);
        self::assertSame(100, $result->height);
    }

    public function testCropImage(): void
    {
        $target = self::$dir . '/crop.jpg';
        $result = GDWrapper::cropImage(self::$jpeg, $target, [ 50, 50 ], [ 100, 100 ], [ 100, 100 ], 70);

        self::assertTrue($result->isValid());
        self::assertSame(100, $result->width);
        self::assertSame(100, $result->height);
    }

    public function testCropImagePreservesAlpha(): void
    {
        $target = self::$dir . '/crop_alpha.png';
        $result = GDWrapper::cropImage(self::$transparentPng, $target, [ 0, 0 ], [ 40, 40 ], [ 40, 40 ], 90);

        self::assertTrue($result->isValid());
        self::assertSame(40, $result->width);
        self::assertSame(40, $result->height);

        $image = imagecreatefrompng($target);
        $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
        $center = imagecolorsforindex($image, imagecolorat($image, 20, 20));

        self::assertSame(127, $corner['alpha']);
        self::assertSame(0, $center['alpha']);
        imagedestroy($image);
    }

    public function testCropImageRejectsInvalidParams(): void
    {
        $cases = [
            'missing keys' => [ [ 'x' => 1, 'y' => 1 ], [ 10, 10 ], [ 10, 10 ] ],
            'non-numeric' => [ [ 'a', 'b' ], [ 10, 10 ], [ 10, 10 ] ],
            'negative coords' => [ [ -1, 0 ], [ 10, 10 ], [ 10, 10 ] ],
            'zero dest' => [ [ 0, 0 ], [ 0, 10 ], [ 10, 10 ] ],
            'zero source' => [ [ 0, 0 ], [ 10, 10 ], [ 10, 0 ] ],
            'out of bounds' => [ [ 350, 250 ], [ 100, 100 ], [ 100, 100 ] ],
        ];

        foreach ($cases as $name => $params) {
            $target = self::$dir . '/crop_invalid_' . md5($name) . '.jpg';
            $result = GDWrapper::cropImage(self::$jpeg, $target, $params[0], $params[1], $params[2]);

            self::assertTrue($result->isError(), $name);
            self::assertNotSame('', $result->getError(), $name);
            self::assertFileDoesNotExist($target, $name);
        }
    }

    public function testFlipWithTarget(): void
    {
        $target = self::$dir . '/flipped.jpg';
        $result = GDWrapper::flip(self::$jpeg, IMG_FLIP_HORIZONTAL, 90, $target);

        self::assertTrue($result->isValid());
        self::assertFileExists($target);
        self::assertSame(400, $result->width);
        self::assertSame(300, $result->height);
    }

    public function testFlipInPlace(): void
    {
        $source = self::$dir . '/flip_in_place.jpg';
        copy(self::$jpeg, $source);

        $result = GDWrapper::flip($source, IMG_FLIP_BOTH, 90);

        self::assertTrue($result->isValid());
        self::assertSame($source, $result->filename);
    }

    public function testRotateWithTargetReturnsTarget(): void
    {
        $target = self::$dir . '/rotated.jpg';
        $result = GDWrapper::rotate(self::$jpeg, 'left', 90, $target);

        self::assertTrue($result->isValid());
        self::assertSame($target, $result->filename);
        self::assertSame(300, $result->width);
        self::assertSame(400, $result->height);
        self::assertFileExists($target);
    }

    public function testRotateZeroDegreesInPlace(): void
    {
        $source = self::$dir . '/rotate_zero.jpg';
        copy(self::$jpeg, $source);

        $result = GDWrapper::rotate($source, '0', 90);

        self::assertTrue($result->isValid());
        self::assertSame(400, $result->width);
        self::assertSame(300, $result->height);
    }

    public function testRotate2DelegatesToRotate(): void
    {
        $target = self::$dir . '/rotated2.jpg';
        $result = GDWrapper::rotate2(self::$jpeg, 'right', 90, $target);

        self::assertTrue($result->isValid());
        self::assertSame($target, $result->filename);
    }

    public function testAddWatermarkWithTarget(): void
    {
        $target = self::$dir . '/watermarked.jpg';
        $result = GDWrapper::addWaterMark(
            self::$jpeg,
            [ 'watermark' => self::$watermark, 'margin' => 10 ],
            GDWrapperInterface::WM_POSITION_RIGHT_BOTTOM,
            90,
            $target
        );

        self::assertTrue($result->isValid());
        self::assertFileExists($target);
        self::assertSame(400, $result->width);
        self::assertSame(300, $result->height);
    }

    public function testAddWatermarkInPlace(): void
    {
        $source = self::$dir . '/watermark_in_place.jpg';
        copy(self::$jpeg, $source);

        $result = GDWrapper::addWaterMark(
            $source,
            [ 'watermark' => self::$watermark, 'margin' => 5 ],
            GDWrapperInterface::WM_POSITION_LEFT_TOP,
            90
        );

        self::assertTrue($result->isValid());
        self::assertSame($source, $result->filename);
    }

    public function testAddWatermarkMissingFileFails(): void
    {
        $target = self::$dir . '/watermark_missing_out.jpg';
        $result = GDWrapper::addWaterMark(
            self::$jpeg,
            [ 'watermark' => self::$dir . '/missing.png', 'margin' => 10 ],
            GDWrapperInterface::WM_POSITION_LEFT_TOP,
            90,
            $target
        );

        self::assertTrue($result->isError());
        self::assertStringContainsString('is not a file', $result->getError());
        self::assertFileDoesNotExist($target);
    }

    public function testAddWatermarkInvalidPositionFails(): void
    {
        $result = GDWrapper::addWaterMark(
            self::$jpeg,
            [ 'watermark' => self::$watermark, 'margin' => 10 ],
            99
        );

        self::assertTrue($result->isError());
        self::assertStringContainsString('Invalid watermark position', $result->getError());
    }

    public function testAddWatermarkMissingParamsFails(): void
    {
        $result = GDWrapper::addWaterMark(self::$jpeg, [], GDWrapperInterface::WM_POSITION_LEFT_TOP);

        self::assertTrue($result->isError());
        self::assertStringContainsString('required', $result->getError());
    }

    public function testApplyImageFilterWithArguments(): void
    {
        $source = self::$dir . '/filter_source.jpg';
        copy(self::$jpeg, $source);

        $result = GDWrapper::applyImageFilter($source, IMG_FILTER_BRIGHTNESS, 50);

        self::assertTrue($result->isValid());
        self::assertInstanceOf(\GdImage::class, $result->getImageData());
        $result->store()->destroyImage();
    }

    public function testApplyImageFilterWithoutArguments(): void
    {
        $source = self::$dir . '/filter_negate.jpg';
        copy(self::$jpeg, $source);

        $result = GDWrapper::applyImageFilter($source, IMG_FILTER_NEGATE);

        self::assertTrue($result->isValid());
        $result->store()->destroyImage();
    }

    public function testApplyImageFilterMissingFile(): void
    {
        $result = GDWrapper::applyImageFilter(self::$dir . '/missing.jpg', IMG_FILTER_NEGATE);

        self::assertTrue($result->isError());
    }

    public function testImageFillColor(): void
    {
        $target = self::$dir . '/filled.png';
        $result = GDWrapper::imageFillColor($target, 120, 80, [ 255 ], 90);

        self::assertTrue($result->isValid());
        self::assertSame(120, $result->width);
        self::assertSame(80, $result->height);
        self::assertFileExists($target);

        $image = imagecreatefrompng($target);
        $pixel = imagecolorsforindex($image, imagecolorat($image, 10, 10));
        self::assertSame(255, $pixel['red']);
        self::assertSame(0, $pixel['green']);
        self::assertSame(0, $pixel['blue']);
        self::assertSame(0, $pixel['alpha']);
        imagedestroy($image);
    }

    public function testImageFillColorClampsValues(): void
    {
        $target = self::$dir . '/filled_clamped.png';
        $result = GDWrapper::imageFillColor($target, 20, 20, [ 300, -5, 0, 200 ], 90);

        self::assertTrue($result->isValid());

        $image = imagecreatefrompng($target);
        $pixel = imagecolorsforindex($image, imagecolorat($image, 5, 5));
        self::assertSame(255, $pixel['red']);
        self::assertSame(0, $pixel['green']);
        self::assertSame(0, $pixel['blue']);
        self::assertSame(127, $pixel['alpha']);
        imagedestroy($image);
    }

    public function testImageFillColorRejectsInvalidColor(): void
    {
        $cases = [
            'associative' => [ 'r' => 255 ],
            'too many' => [ 1, 2, 3, 4, 5 ],
            'non-numeric' => [ 'a', 0, 0 ],
            'empty' => [],
        ];

        foreach ($cases as $name => $color) {
            $target = self::$dir . '/filled_invalid_' . md5($name) . '.png';
            $result = GDWrapper::imageFillColor($target, 10, 10, $color);

            self::assertTrue($result->isError(), $name);
            self::assertNotSame('', $result->getError(), $name);
            self::assertFileDoesNotExist($target, $name);
        }
    }

    public function testWebpQuality(): void
    {
        $target = self::$dir . '/quality.webp';
        $result = GDWrapper::resizeImageAspect(self::$webp, $target, 100, 100, 55);

        self::assertTrue($result->isValid());
        self::assertSame(55, $result->quality);
    }

    public function testHelpersReturnImageInfo(): void
    {
        $target = self::$dir . '/helper.jpg';
        $result = getfixedpicture(self::$jpeg, $target, 80, 80);

        self::assertInstanceOf(GDImageInfo::class, $result);
        self::assertTrue($result->isValid());
        self::assertSame('80x80', $result->getWH());
    }
}
