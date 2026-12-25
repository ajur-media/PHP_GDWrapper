# PHP_GDWrapper

Обёртка над GD для типовых операций с изображениями: ресайз, кроп, поворот, отражение, вотермарк, фильтры.

## Требования

- PHP `^8.2` (проверено на 8.2, CI: 8.2 / 8.3 / 8.4)
- `ext-gd`
- `psr/log` `^3.0`

## Установка

```
composer require ajur-media/php_gdwrapper
```

## Инициализация

```
GDWrapper::init($options = [], $logger = null): void
```

- `$options` — опции через ассоциативный массив (пустой массив = опции по умолчанию):
  - `JPEG_COMPRESSION_QUALITY` — качество JPEG, [0..100], по умолчанию `92`
  - `WEBP_COMPRESSION_QUALITY` — качество WEBP, [0..100], по умолчанию `80`
  - `PNG_COMPRESSION_QUALITY` — сжатие PNG, [0..9], по умолчанию `0`
- `$logger` — логгер, реализующий `Psr\Log\LoggerInterface` (например, Monolog или `Arris\AppLogger::scope()`), либо `null`.
  Если логгер не передан (или `init()` не вызывался) используется `Psr\Log\NullLogger`.

Значения опций нормализуются в допустимый диапазон; не заданные опции берут значения по умолчанию.

Пример:

```
use AJUR\Wrappers\GDWrapper;
use Arris\AppLogger;

AppLogger::addScope('gdwrapper', [ 'gd_error.log' , Logger::ERROR, 'enabled' => getenv('LOGGING.GDWRAPPER_ERRORS')]);

GDWrapper::init([], AppLogger::scope('gdwrapper'));
```

Логгируется только уровень `error` — проблемы загрузки исходника/вотермарка и сохранения файла.

## GDImageInfo

Все методы `GDWrapper` возвращают экземпляр `GDImageInfo`:

```json
{
  "valid": true,
  "error_message": "",
  "width": 200,
  "height": 135,
  "type": 2,
  "mime": "image/jpeg",
  "mime_extension": ".jpeg",
  "filename": "test_RIA.jpg",
  "extension": "jpg",
  "quality": 40,
  "data": null
}
```

- `extension` — расширение из имени файла (без точки)
- `mime` — mime-тип файла
- `mime_extension` — расширение на основе mime-типа (с точкой)
- `quality` — качество сохранения изображения
- `type` — одна из констант `IMAGETYPE_*`
- `valid` / `error_message` — результат последней обработки и текст ошибки
- `isValid()` / `isError()` / `getError()` — helper-методы

Важно: методы не бросают исключения при ошибках работы с файлами — проверяйте `isValid()` / `isError()`.

## Методы GDWrapper

### `cropImage(string $fn_source, string $fn_target, array $xy_source, array $wh_dest, array $wh_source, $quality = null): GDImageInfo`

CROP изображения с сохранением в файл.

### `resizeImageAspect(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo`

Вписывает изображение в указанные размеры с сохранением пропорций.

### `resizePictureAspect(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo`

Ресайзит изображение по ширине (если оно шире `$maxwidth`).

### `verticalImage(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, $image_quality = null): GDImageInfo`

Масштабирует изображение по высоте `$maxheight`.

### `getFixedPicture(string $fn_source, string $fn_target, int $maxwidth, int $maxheight, ?int $image_quality = null): GDImageInfo`

Ресайзит и центрированно обрезает изображение до фиксированных `$maxwidth x $maxheight`.

### `addWaterMark(string $fn_source, array $params, int $pos_index, $quality = null, string $fn_target = ''): GDImageInfo`

Добавляет вотермарк.

- `$params` — `['watermark' => имя файла, 'margin' => отступ]`
- `$pos_index` — позиция: `WM_POSITION_LEFT_TOP = 1`, `WM_POSITION_RIGHT_TOP = 2`, `WM_POSITION_RIGHT_BOTTOM = 3`, `WM_POSITION_LEFT_BOTTOM = 4`
- `$quality` — качество сохранения
- `$fn_target` — целевой файл; если не указан, `$fn_source` перезаписывается

При отсутствии файла вотермарка или неверных параметрах возвращается невалидный `GDImageInfo` с сообщением об ошибке.

### `rotate(string $fn_source, $roll_direction = "", $quality = null, string $fn_target = ''): GDImageInfo`

Поворот изображения. `$roll_direction`: `left`, `right` или угол в градусах. Возвращает `GDImageInfo` целевого файла.

### `rotate2(string $fn_source, string $roll_direction = "", $quality = null, string $fn_target = ''): GDImageInfo`

Legacy-обёртка над `rotate()`.

### `flip(string $fn_source, int $mode, $quality = null, string $fn_target = ''): GDImageInfo`

Переворачивает изображение. `$mode` — одна из констант `IMG_FLIP_HORIZONTAL`, `IMG_FLIP_VERTICAL`, `IMG_FLIP_BOTH`.

### `applyImageFilter(string $fn_source, int $filter, ...$args): GDImageInfo`

Применяет `imagefilter()` к изображению и возвращает `GDImageInfo` с GD-ресурсом в `getImageData()`. Для сохранения результата вызовите `store()` и затем `destroyImage()` у возвращённого объекта.

```
GDWrapper::applyImageFilter('source.png', IMG_FILTER_BRIGHTNESS, 40)
    ->store()
    ->destroyImage();
```

### `imageFillColor(string $fn_target, int $width, int $height, array $color, $quality = null): GDImageInfo`

Создаёт файл, залитый цветом. `$color` — массив из 4 int `[R, G, B, A]`; alpha: `0` — непрозрачный, `127` — прозрачный. Недостающие значения заполняются нулями.

## Helpers

В `helpers.php` доступны глобальные функции-обёртки: `cropimage()`, `getfixedpicture()`, `resizeimageaspect()`, `verticalimage()`, `resizepictureaspect()`, `toRange()`.

## Тесты

```
composer install
composer test
```

Или напрямую:

```
php vendor/bin/phpunit
```
