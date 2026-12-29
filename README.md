# Perique Build

Builds a WordPress plugin with its own copy of its Composer packages, checks it, then runs the plugin's tests on the finished zip.

Two plugins which use the same package can break each other, as PHP only loads one copy of a class. This moves your packages into your own namespace, so `PinkCrab\Perique` becomes `My_Plugin\Vendor\PinkCrab\Perique` in the zip. Your code stays as it is.

## Set up

Needs PHP 8.2 or later, and Composer.

```bash
composer require --dev pinkcrab/perique-build
vendor/bin/perique-build init
```

`init` makes `perique-build.php`, a GitHub workflow, and adds the build folders to `.gitignore`. Check the list of files in `perique-build.php`, as that is what goes in the zip.

## Commands

| Command | What it does |
|---|---|
| `perique-build build` | Builds `dist/<plugin>` and its zip, then checks it |
| `perique-build check` | Checks what was last built |
| `perique-build test` | Runs your tests on the zip. Anything else you add is passed to PHPUnit |
| `perique-build test --beside` | The same, with another Perique plugin already running |
| `perique-build release` | All of it |

Your own `vendor` folder is never changed.

## Settings

`perique-build.php` returns an array. Only `files` is needed.

| Name | What it is | When left out |
|---|---|---|
| `files` | The files and folders which go in the zip | |
| `slug` | The plugin's folder on a site | From `name` in `composer.json` |
| `prefix` | The namespace the packages move into | Your first namespace, then `\Vendor` |
| `hooks` | The start of each hook to rename | `PinkCrab/` and `pinkcrab/` |
| `tests` | The files and folders your tests need | `tests` and `phpunit.xml.dist` |
| `patchers` | Your own [php-scoper patchers](https://github.com/humbug/php-scoper/blob/main/docs/configuration.md#patchers) | None |
| `ignore` | Names the check should not report | None |

## Names

You do not have to list the functions and classes of WordPress, WooCommerce or any other plugin. The build reads every name your packages declare, and only changes those.

It also changes:

- **Names put together while the plugin runs**, such as `"Dompdf\\Adapter\\$name"`.
- **Perique's hooks**, so `PinkCrab/App/Boot/app_config_values` becomes `my-plugin/PinkCrab/App/Boot/app_config_values`. Two plugins then never answer each other's.
- **The files Composer always loads.** Composer loads each one once for the whole site, so without this a second plugin is left without its functions.

## The check

A wrong name often gives no error, it only turns a feature off. The check stops the build if:

- a prefixed name is not in the plugin
- a package's name was left without its prefix
- any of your own files is not valid PHP

## Tests

Your tests are changed to match, then run on the opened zip. PHPUnit is loaded without your packages, so anything still using an unprefixed name fails as it would on a site.

Your tests need `wp-phpunit/wp-phpunit`, and to load WordPress and the plugin from their own bootstrap file.

## Moving a live plugin over

Look for anything your plugin saves with a class name in it, such as a saved PHP object. The class has a new name in the zip, so the saved one can not be read. `pinkcrab/wp-db-migrations` saves its log this way.

## License

MIT
