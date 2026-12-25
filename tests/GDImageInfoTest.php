<?php

declare(strict_types=1);

namespace AJUR\Wrappers\Tests;

use AJUR\Wrappers\GDImageInfo;
use PHPUnit\Framework\TestCase;

class GDImageInfoTest extends TestCase
{
    private static string $dir;
    private static string $jpeg;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/gdimageinfo_tests_' . uniqid('', true);
        mkdir(self::$dir, 0777, true);

        self::$jpeg = self::$dir . '/source.jpg';
        $image = imagecreatetruecolor(120, 80);
        $color = imagecolorallocate($image, 200, 30, 30);
        imagefilledrectangle($image, 0, 0, 119, 79, $color);
        imagejpeg($image, self::$jpeg, 90);
        imagedestroy($image);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir(self::$dir);
    }

    public function testEmptyFilenameIsInvalid(): void
    {
        $info = new GDImageInfo();

        self::assertTrue($info->isError());
        self::assertFalse($info->isValid());
        self::assertSame('', $info->filename);
        self::assertSame('', $info->mime_extension);
    }

    public function testLoadAndGetFileInfo(): void
    {
        $info = new GDImageInfo(self::$jpeg);
        $info->getFileInfo();

        self::assertTrue($info->isValid());
        self::assertSame(120, $info->width);
        self::assertSame(80, $info->height);
        self::assertSame(IMAGETYPE_JPEG, $info->type);
        self::assertSame('image/jpeg', $info->mime);
        self::assertSame('.jpeg', $info->mime_extension);
        self::assertSame('120x80', $info->getWH());
    }

    public function testLoadMissingFile(): void
    {
        $info = new GDImageInfo(self::$dir . '/nope.jpg');
        $info->load();

        self::assertTrue($info->isError());
        self::assertSame(self::$dir . '/nope.jpg is not a file', $info->getError());
    }

    public function testLoadUnsupportedFile(): void
    {
        $file = self::$dir . '/text.txt';
        file_put_contents($file, 'not an image');

        $info = new GDImageInfo($file);
        $info->load();

        self::assertTrue($info->isError());
        self::assertNotSame('', $info->getError());
        @unlink($file);
    }

    public function testStoreWithoutDataFailsGracefully(): void
    {
        $info = new GDImageInfo(self::$dir . '/out.jpg');
        $info->store();

        self::assertTrue($info->isError());
        self::assertStringContainsString('no image data', $info->getError());
    }

    public function testDoubleDestroyIsIdempotent(): void
    {
        $info = new GDImageInfo(self::$jpeg);
        $info->load();

        self::assertInstanceOf(\GdImage::class, $info->getImageData());
        self::assertSame($info, $info->destroyImage());
        self::assertNull($info->getImageData());
        self::assertSame($info, $info->destroyImage());
    }

    public function testCloneAndSetFilename(): void
    {
        $target = GDImageInfo::clone(self::$jpeg, self::$dir . '/cloned.jpg');

        self::assertTrue($target->isValid());
        self::assertSame(self::$dir . '/cloned.jpg', $target->filename);
        self::assertSame('jpg', $target->extension);
        $target->destroyImage();
    }

    public function testChangeExtension(): void
    {
        $info = new GDImageInfo(self::$dir . '/image.jpg');
        $info->changeExtension('png');

        self::assertSame('png', $info->extension);
        self::assertSame(self::$dir . '/image.png', $info->filename);
    }

    public function testSetCompressionQuality(): void
    {
        $jpg = new GDImageInfo('a.jpeg');
        $jpg->setCompressionQuality(77);
        self::assertSame(77, $jpg->quality);

        $jpgDefault = new GDImageInfo('a.jpg');
        $jpgDefault->setCompressionQuality();
        self::assertSame(92, $jpgDefault->quality);

        $png = new GDImageInfo('a.png');
        $png->setCompressionQuality(5);
        self::assertSame(5, $png->quality);

        $pngClamped = new GDImageInfo('a.png');
        $pngClamped->setCompressionQuality(50);
        self::assertSame(9, $pngClamped->quality);
    }

    public function testStoreAndLoadRoundtrip(): void
    {
        $target = self::$dir . '/roundtrip.png';

        $info = new GDImageInfo(self::$jpeg);
        $info->load();
        $info->setFilename($target);
        $info->changeExtension('png');

        self::assertTrue($info->store()->isValid());
        self::assertFileExists($target);
        self::assertSame(IMAGETYPE_PNG, $info->type);
        $info->destroyImage();
    }
}
