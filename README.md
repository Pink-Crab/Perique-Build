# Perique Build

![alt text](https://img.shields.io/badge/Current_Version-1.0.1-green.svg?style=flat " ")
[![Open Source Love](https://badges.frapsoft.com/os/mit/mit.svg?v=102)](https://github.com/ellerbrock/open-source-badge/)
[![Tests [PHP8.2-8.4]](https://github.com/Pink-Crab/Perique-Build/actions/workflows/php.yaml/badge.svg)](https://github.com/Pink-Crab/Perique-Build/actions/workflows/php.yaml)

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

A full example:

```php
return array(
	'slug'     => 'my-plugin',
	'prefix'   => 'My_Plugin\\Vendor',
	'files'    => array( 'my-plugin.php', 'src', 'views', 'assets', 'LICENSE' ),
	'hooks'    => array( 'PinkCrab/', 'pinkcrab/' ),
	'tests'    => array( 'tests', 'phpunit.xml.dist' ),
	'ignore'   => array( 'Some\\Package\\Optional_Class' ),
	'patchers' => array(
		static function ( string $file, string $prefix, string $code ): string {
			return str_ends_with( $file, 'src/Names.php' ) ? str_replace( 'Old', "$prefix\\Old", $code ) : $code;
		},
	),
);
```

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

Your tests need PHPUnit in `require-dev`, and to load the plugin from their own bootstrap file. For tests which use WordPress, add `wp-phpunit/wp-phpunit` and load it there too. If there is a `wordpress` folder in your plugin, the tests can use it.

`--beside` loads an unprefixed copy of all your packages first, as another plugin on the site would. If you use Perique, it starts a second Perique app too. Run the tests both ways, as each finds faults the other can not. `release` does.

## GitHub

`init` adds `.github/workflows/build.yml`:

- **On a pull request**, it runs `perique-build release` and keeps the zip with the run.
- **When you publish a release**, it does the same, then adds that zip to the release. If anything fails, nothing is added.

It uses the PHP version `init` was run with, as your `composer.lock` may not install on an older one. It starts MySQL 8.4 with a database called `pc_core_tests`, and `root` as the user with `crab` as the password. Change it if your tests use something else.

## Moving a live plugin over

Look for anything your plugin saves with a class name in it, such as a saved PHP object. The class has a new name in the zip, so the saved one can not be read. `pinkcrab/wp-db-migrations` saves its log this way.

## If it goes wrong

| What it says | What to do |
|---|---|
| `... is prefixed, but is not in the plugin` | Your code uses something the package does not have. If that is meant, such as after `class_exists()`, add it to `ignore` |
| `... is in the plugin, but is not prefixed here` | A package's name was not changed. Change it with one of your `patchers` |
| `... is not the php-scoper expected` | The download is broken. Delete the file it names, and build again |
| `"..." is on the list of files` | It is in `files`, but not in your plugin |

## Working on this package

```bash
composer install
composer all
```

The tests build a small plugin for real. The first run downloads php-scoper.

## License

MIT

## Change Log
* 1.0.1 - `init` puts the PHP version it is run with in the GitHub workflow, as `composer.lock` may not install on an older one.
* 1.0.0 - First release.
