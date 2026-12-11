<p align="center">
  <a href="https://taselo.com/gallery"><img src=".github/banner.png" alt="Taselo Gallery: every photo in its place." width="100%"></a>
</p>

# Taselo Gallery

Fast, beautiful galleries for WordPress with no gaps: nine layouts, full control of the design and a lightbox for mouse, keyboard and touch.

| | |
|---|---|
| ![A gallery on a site: the showcase layout, with categories and no gaps.](.github/screenshot-1.jpg) | ![The panel: the real gallery on one side, the layouts and their options on the other.](.github/screenshot-2.jpg) |
| A gallery on a site, with categories and no gaps. | The panel: the real gallery on one side, its options on the other. |
| ![The lightbox, with zoom, slideshow, thumbnails and a link for each photo.](.github/screenshot-3.jpg) | ![Eight layouts: grid, bento, masonry, justified, showcase, wide first, curtains and carousel.](.github/screenshot-4.jpg) |
| The lightbox, with zoom, slideshow and thumbnails. | Eight layouts. |

This is the source code of the free plugin [Taselo Gallery](https://wordpress.org/plugins/taselo-gallery/), with its JavaScript and CSS as we write them (on WordPress.org the same files are minified), plus the `tokens/` folder (see below) and the pictures of this page (`.github/`). Guide: [taselo.com/docs/gallery](https://taselo.com/docs/gallery).

## Source code

Every JavaScript and CSS file is human-readable here, as it was written: nothing is bundled or transpiled. The one exception is PDF.js by Mozilla, in `assets/pdf`, as it is released ([its source](https://github.com/mozilla/pdf.js)). The plugin on WordPress.org has the same files, under the same names, minified one by one with [esbuild](https://esbuild.github.io):

```
npx esbuild@0.28.2 $(find . -name '*.js' -not -path './assets/pdf/*') --minify --target=esnext --charset=utf8 --outdir=. --outbase=. --allow-overwrite
npx esbuild@0.28.2 $(find . -name '*.css' -not -path './assets/pdf/*') --minify-whitespace --target=esnext --charset=utf8 --outdir=. --outbase=. --allow-overwrite
```

It works without this step too. Put this folder in `wp-content/plugins/taselo-gallery` and it works.

- `taselo-gallery.php` – the plugin.
- `includes/` – the PHP of the plugin: the panel, the block, the Elementor widget, the Divi module, the Bricks element, the imports from other plugins, WPML and Polylang.
- `layouts/` – the PHP and CSS of each layout.
- `blocks/` – the block (`block.json`).
- `assets/js/` – the panel (`tsl-editor.js`), the block, the Elementor widget and the gallery in the page.
- `assets/engine/` – the lightbox, the web component of the gallery and the Taselo Hub screen, shared with other Taselo plugins.
- `assets/css/` – the styles.
- `framework/` – the PHP shared with other Taselo plugins, with its namespace and text domain changed to this plugin's (`Taselo\Gallery\Framework`, `taselo-gallery`).

Two files are written by a tool, and both are plain text you can read:

- `assets/css/tsl-tokens.css` – the colours, type and sizes of the design of Taselo, as CSS custom properties. Its source is `tokens/tokens.json`, and `tokens/tokens.py` writes it (Python 3, nothing to install). The `tokens/` folder is only here, not in the plugin on WordPress.org:

  ```bash
  python3 tokens/tokens.py
  ```

- `languages/taselo-gallery.pot` – the list of the texts to translate, made from the PHP files with `xgettext` (GNU gettext). WP-CLI makes the same list:

  ```bash
  wp i18n make-pot . languages/taselo-gallery.pot
  ```

## Contributing

Issues and pull requests are welcome. The plugin is made in a larger repository with the other Taselo products: a change accepted here is brought there and comes back with the next version.

## License

GPLv2 or later. See [LICENSE](LICENSE). The photos in the pictures of this page are CC0 (public domain).
