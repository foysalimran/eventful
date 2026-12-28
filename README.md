# Eventful

Events calendar for WordPress with its own event management, plus event slider, carousel, grid, list and timeline layouts. Works with or without [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/).

This is the source of the free plugin.

- **Install:** [Eventful on WordPress.org](https://wordpress.org/plugins/eventful/)
- **Documentation and demos:** [wpeventful.com](https://wpeventful.com/)
- **Help:** the [support forum](https://wordpress.org/support/plugin/eventful/)
- **Security reports:** see [SECURITY.md](.github/SECURITY.md), not the issues or the forum

## Development

- `src/`: the plugin. `core/`: the event management it shares with Eventful Pro.
- `eventful-admin/` and `core/admin-src/`: the admin screens (React). Build them with `bash tools/build-admin.sh`, on the Node version in `eventful-admin/.nvmrc`.
- `tools/tests/`: the test suites that run in GitHub Actions.
- [RELEASING.md](RELEASING.md): how a version gets to WordPress.org.

## License

GPLv2 or later, see [the license](https://www.gnu.org/licenses/gpl-2.0.html).
