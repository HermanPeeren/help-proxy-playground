# Help pages through the new proxy: playground

A temporary demonstration of the Joomla Help pages with a staging version of the help proxy. A Joomla 6 and a Joomla 3 site run in your browser, logged in on a page of the administrator with a **Help** button.

**[Open the playground](https://hermanpeeren.github.io/help-proxy-playground/start.html)**

- Joomla 6.2.2: Help shows the page of [guide.joomla.org](https://guide.joomla.org/).
- Joomla 3.10.12 (PHP 8.3): Help shows a static copy of the page of the old wiki.

The only difference from a normal site is the setting `helpurl`:

```php
public $helpurl = 'https://help-staging.hermanpeeren.nl/proxy?keyref=Help{major}{minor}:{keyref}&lang={langcode}';
```

Built with [Joomla Playground](https://github.com/joomla-projects/joomla-playground). Joomla 3 is unsupported and is here only to show its Help pages.

## Build

```
php build.php <joomla-playground folder> <Joomla 3 Full Package zip>
node test.mjs <address of the playground>
```

`build.php` needs a `node_modules` folder here with the packages of joomla-playground (a link will do). `joomla3/mysqlonsqlite.php` is the database driver for Joomla 3 on SQLite, `joomla3/install.php` installs the site. The built site is in the branch `gh-pages`.

## License

GNU General Public License version 2 or later.
