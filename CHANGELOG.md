# 1.100.3

- [*] `cropImage()`: сохранение альфа-канала PNG/GIF
- [*] `cropImage()`: валидация массивов координат/размеров и выход за границы исходника
- [*] `imageFillColor()`: валидация массива цвета, клампинг RGB/alpha
- [+] тесты на альфу при crop и валидацию параметров
- [+] makefile (`make test`)

# 1.100.2

- [R] composer: удалён неиспользуемый `ext-ffi`, `psr/log` зафиксирован как `^3.0`
- [R] включена платформа-проверка Composer, обновлён `composer.lock`
- [+] PHPUnit-тесты (`composer test`), `phpunit.xml.dist`
- [+] CI GitHub Actions: PHP 8.2 / 8.3 / 8.4, линт и тесты
- [*] README обновлён, добавлены LICENSE (MIT), Rector-конфиг для PHP 8.4
- [*] `.gitattributes` / `.gitignore` приведены в порядок, удалён ad-hoc `test.php`

# 1.100.1

- [R] PHP 8.4: явные nullable-параметры (`?LoggerInterface`, `?int`)
- [*] `init()`: исправлены качества по умолчанию, `NullLogger` при `null`
- [*] `flip()`: исправлена работа с `imageflip()`
- [*] `rotate()`: возвращается `target`, исправлен поворот на 0/360 градусов
- [*] `applyImageFilter()`: исправлена передача аргументов, добавлен в интерфейс
- [*] `addWaterMark()`: исправлена обработка ошибок вотермарка, валидация параметров
- [*] `GDImageInfo`: защита `store()`/`destroyImage()`, исправления `load()`, `jpeg` в `setCompressionQuality()`
- [*] приведение размеров к `int`, убраны deprecation float→int (PHP 8.2+)
- [*] helpers: удалён неиспользуемый интерфейс `GDWrapperHelpers`, исправлены docblock'и

# 1.99.0

- [R] PHP 7.4 & PHP 8.0 compatible version
- [+] `applyImageFilter` method
- [+] GDImageException class

# 1.3.0

- Latest PHP7.4 version. It will not work on PHP8, 'cause in PHP8 Image is `GdImage`, not an abstract `resource` (fixed!)

# 1.2.1

- [+] isValid/isError helper methods

# 1.2.0

- [+] метод `GDImageInfo::setFilename()`
- [+] метод `GDImageInfo::getWH()`
- [+] метод `GDImageInfo::getError()`
- [*] BMP всегда сохраняется с RLE-сжатием

# 1.1

Теперь PNG всегда сохраняется с дефолтным качеством для библиотеки zlib (= -1)

# 1.0 

* Работа с файлами (как контейнерами данных) ведется теперь через служебный класс GDImageInfo
* GDImageInfo реализует ряд методов, описанных в интерфейсе.
* Все методы GDWrapper и GDImageInfo возвращают экземпляр класса GDImageInfo   

