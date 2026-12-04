# Taselo Gallery

Fast, beautiful galleries for WordPress with no gaps: eight layouts, full control of the design and a lightbox for mouse, keyboard and touch.

This is the source code of the free plugin [Taselo Gallery](https://wordpress.org/plugins/taselo-gallery/), the same files that are on WordPress.org. Guide: [taselo.com/docs/gallery](https://taselo.com/docs/gallery).

## Source code

Every JavaScript and CSS file is its own human-readable source code, as it was written: nothing is minified, bundled, transpiled or compiled, and there is no build step. Put this folder in `wp-content/plugins/taselo-gallery` and it works.

- `taselo-gallery.php` – the plugin.
- `includes/` – the PHP of the plugin: the panel, the block, the Elementor widget, the Divi module, the Bricks element, the imports from other plugins, WPML and Polylang.
- `layouts/` – the PHP and CSS of each layout.
- `blocks/` – the block (`block.json`).
- `assets/js/` – the panel (`tsl-editor.js`), the block, the Elementor widget and the gallery in the page.
- `assets/engine/` – the lightbox, the web component of the gallery and the Taselo Hub screen, shared with other Taselo plugins.
- `assets/css/` – the styles. `tsl-tokens.css` is the list of colours and sizes of the design of Taselo, as plain CSS custom properties.
- `framework/` – the PHP shared with other Taselo plugins, with its namespace and text domain changed to this plugin's (`Taselo\Gallery\Framework`, `taselo-gallery`).

The only generated file is `languages/taselo-gallery.pot`, the list of the texts to translate. To make it again, with WP-CLI:

```bash
wp i18n make-pot . languages/taselo-gallery.pot
```

## Contributing

Issues and pull requests are welcome. The plugin is made in a larger repository with the other Taselo products: a change accepted here is brought there and comes back with the next version.

## License

GPLv2 or later. See [LICENSE](LICENSE).
