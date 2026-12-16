<?php
/**
 * GitHub updater drop-in for WordPress plugins.
 *
 * Copy this file unchanged into any plugin. It declares no global classes or functions,
 * so any number of plugins can ship their own copy and be active at the same time.
 *
 * Setup, in the main plugin file:
 *   1. Plugin header:   Update URI: https://github.com/OWNER/REPO
 *   2. Top-level code:  (require __DIR__ . '/includes/github-updater.php')(__FILE__);
 *      Not inside a hook or a dependency check, so updates keep working even when
 *      the plugin's dependencies are missing.
 *
 * Releasing: bump "Version:" in the plugin header, then push a tag "vX.Y.Z". If the GitHub
 * release has an asset named SLUG.zip (SLUG = main file name without ".php") it is used,
 * otherwise the tag's source zip. The tag may differ from the header: the header wins.
 *
 * Private repositories: add to wp-config.php
 *   define('GITHUB_UPDATER_TOKEN', 'github_pat_...');
 * A fine-grained token with "Contents: Read-only" on the repositories is enough. A token also
 * raises GitHub's API rate limit for public repositories. Per plugin, use the filter:
 *   add_filter('github_updater_token', function ($token, $plugin_basename) { return $token; }, 10, 2);
 *
 * What it does:
 * - Keeps the plugin's folder name. GitHub zips contain "REPO-main/", "REPO-1.2.3/" or
 *   "OWNER-REPO-SHA/" folders. Updates, and manual uploads of this plugin, are renamed to
 *   the folder the plugin is installed in. The plugin stays active, and an upload shows
 *   "Replace current with uploaded" instead of installing a second copy.
 * - Shows updates from the latest GitHub release (or the highest version tag) in
 *   Dashboard > Updates and on the Plugins screen, with "View details".
 *   Results are cached for 6 hours; "Check again" on Dashboard > Updates skips the cache.
 * - Problems go to debug.log when WP_DEBUG is on, prefixed with "[github-updater]".
 *
 * First install: use the release zip SLUG.zip (wp-admin upload, or WP-CLI with its URL).
 * Until the plugin is installed and active, this code cannot rename anything.
 *
 * @version 1.0.0
 * @license GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

return function ($plugin_file) {
    return new class ($plugin_file) {

        /**
         * Absolute path of the main plugin file.
         *
         * @var string
         */
        private $file;

        /**
         * Plugin basename, e.g. "my-plugin/my-plugin.php".
         *
         * @var string
         */
        private $basename;

        /**
         * Header values of the installed plugin, read on first use.
         *
         * @var array|null
         */
        private $headers;

        /**
         * Release found during this request: array, false (none), or null (not looked up yet).
         *
         * @var array|false|null
         */
        private $release;

        /**
         * Register the hooks.
         *
         * @param string $file Absolute path of the main plugin file.
         */
        public function __construct($file)
        {
            $this->file     = $file;
            $this->basename = plugin_basename($file);

            add_filter('update_plugins_github.com', array($this, 'update_info'), 10, 3);
            add_filter('plugins_api', array($this, 'plugin_info'), 20, 3);
            add_filter('upgrader_source_selection', array($this, 'keep_folder'), 99, 4);
            add_filter('upgrader_pre_download', array($this, 'download_private'), 10, 3);
        }

        /**
         * Update data for this plugin (WordPress 5.8+ hook for plugins with an "Update URI").
         * WordPress decides whether it is newer than the installed version.
         *
         * @param array|false $update      Update data from other filters.
         * @param array       $plugin_data Installed plugin headers.
         * @param string      $plugin_file Plugin basename.
         * @return array|false
         */
        public function update_info($update, $plugin_data, $plugin_file)
        {
            if ($plugin_file !== $this->basename) {
                return $update;
            }
            $release = $this->release();
            if (!$release) {
                return $update;
            }

            return array(
                'slug'         => $this->slug(),
                'version'      => $release['version'],
                'url'          => $release['url'],
                'package'      => $release['package'],
                'requires'     => $release['requires'],
                'requires_php' => $release['requires_php'],
                'tested'       => $release['tested'],
            );
        }

        /**
         * Data for the "View details" popup.
         *
         * @param false|object|array $result Result from other filters.
         * @param string             $action API action.
         * @param object             $args   API arguments.
         * @return false|object|array
         */
        public function plugin_info($result, $action, $args)
        {
            if ('plugin_information' !== $action || !is_object($args) || empty($args->slug) || $args->slug !== $this->slug()) {
                return $result;
            }
            $release = $this->release();
            if (!$release) {
                return $result;
            }

            $headers = $this->headers();
            $author  = esc_html($headers['Author']);
            if ('' !== $headers['AuthorURI']) {
                $author = '<a href="' . esc_url($headers['AuthorURI']) . '">' . $author . '</a>';
            }
            $changelog = '' !== $release['notes']
                ? wp_kses_post($release['notes'])
                : '<p><a href="' . esc_url($release['url']) . '">' . esc_html($release['tag']) . '</a></p>';

            return (object) array(
                'name'          => $headers['Name'],
                'slug'          => $this->slug(),
                'version'       => $release['version'],
                'author'        => $author,
                'homepage'      => '' !== $headers['PluginURI'] ? $headers['PluginURI'] : 'https://github.com/' . $this->repo(),
                'requires'      => $release['requires'],
                'requires_php'  => $release['requires_php'],
                'tested'        => $release['tested'],
                'last_updated'  => $release['published'],
                'download_link' => $release['package'],
                'sections'      => array(
                    'description' => '<p>' . wp_kses_post($headers['Description']) . '</p>',
                    'changelog'   => $changelog,
                ),
            );
        }

        /**
         * Rename the extracted folder of a zip ("repo-main", "repo-1.2.3", "owner-repo-sha")
         * to the folder this plugin is installed in, for updates of this plugin and for
         * manual uploads of this plugin.
         *
         * @param string|WP_Error $source        Extracted folder of the package.
         * @param string          $remote_source Working folder that contains $source.
         * @param WP_Upgrader     $upgrader      Upgrader instance.
         * @param array           $hook_extra    Extra arguments of the upgrade.
         * @return string|WP_Error
         */
        public function keep_folder($source, $remote_source, $upgrader = null, $hook_extra = array())
        {
            global $wp_filesystem;

            $folder = dirname($this->basename);
            if (is_wp_error($source) || '.' === $folder || !is_array($hook_extra) || !is_object($wp_filesystem)) {
                return $source;
            }

            $is_update = isset($hook_extra['plugin']) && $hook_extra['plugin'] === $this->basename;
            $is_upload = !isset($hook_extra['plugin'])
                && isset($hook_extra['type'], $hook_extra['action'])
                && 'plugin' === $hook_extra['type']
                && 'install' === $hook_extra['action']
                && $this->is_this_plugin($source);

            if (!$is_update && !$is_upload) {
                return $source;
            }
            // Already the right name, or files at the zip root (no folder to rename).
            if (basename($source) === $folder || untrailingslashit($source) === untrailingslashit($remote_source)) {
                return $source;
            }

            $target = trailingslashit($remote_source) . $folder;
            if (!$wp_filesystem->move(untrailingslashit($source), $target)) {
                return new WP_Error(
                    'github_updater_rename_failed',
                    sprintf('Could not rename the plugin folder "%1$s" to "%2$s".', basename($source), $folder)
                );
            }
            $this->log(sprintf('Renamed the package folder "%1$s" to "%2$s".', basename($source), $folder));

            return trailingslashit($target);
        }

        /**
         * Private repositories: GitHub API downloads need the token, but the file storage
         * GitHub redirects to rejects it. So request the API URL without following the
         * redirect, then download the redirect target without the token.
         *
         * @param false|string|WP_Error $reply    Result from other filters.
         * @param string                $package  Package URL.
         * @param WP_Upgrader           $upgrader Upgrader instance.
         * @return false|string|WP_Error Path of the downloaded file, or $reply.
         */
        public function download_private($reply, $package, $upgrader = null)
        {
            $repo = $this->repo();
            if (false !== $reply || '' === $repo || '' === $this->token()
                || 0 !== stripos((string) $package, 'https://api.github.com/repos/' . $repo . '/')) {
                return $reply;
            }
            if (is_object($upgrader) && isset($upgrader->skin)) {
                $upgrader->skin->feedback('downloading_package', $package);
            }

            // Release assets need "octet-stream" to get the file instead of its JSON description;
            // the zipball endpoint rejects that header (HTTP 415) and wants the default one.
            $accept   = false !== strpos($package, '/releases/assets/') ? 'application/octet-stream' : 'application/vnd.github+json';
            $response = wp_remote_get(
                $package,
                array(
                    'timeout'     => 30,
                    'redirection' => 0,
                    'headers'     => $this->request_headers($accept),
                )
            );
            $location = is_wp_error($response) ? '' : (string) wp_remote_retrieve_header($response, 'location');
            if ('' === $location) {
                $error = is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response);
                $this->log('Download failed: ' . $error);
                return new WP_Error('github_updater_download_failed', 'Could not download the update from GitHub: ' . $error);
            }
            if (!function_exists('download_url')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            return download_url($location, 300);
        }

        /**
         * Latest release, cached per plugin in a site transient.
         *
         * @return array|false
         */
        private function release()
        {
            if (null !== $this->release) {
                return $this->release;
            }

            // The download URL depends on whether a token is set, so that is part of the key.
            $key    = 'github_updater_' . md5($this->basename . ('' !== $this->token() ? '|token' : ''));
            $cached = $this->force_check() ? false : get_site_transient($key);
            if (is_array($cached) && array_key_exists('release', $cached)) {
                $this->release = $cached['release'];
                return $this->release;
            }

            $release = $this->fetch_release();
            if (is_wp_error($release)) {
                $this->log($release->get_error_message());
                $release = false;
            }
            set_site_transient($key, array('release' => $release), $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
            $this->release = $release;

            return $release;
        }

        /**
         * Ask GitHub for the latest release (or the highest version tag) and read the
         * plugin header at that tag.
         *
         * @return array|WP_Error
         */
        private function fetch_release()
        {
            $repo = $this->repo();
            if ('' === $repo) {
                return new WP_Error('github_updater_config', 'The "Update URI" header must look like https://github.com/OWNER/REPO.');
            }

            $tag   = '';
            $notes = '';
            $date  = '';
            $asset = null;

            $data = $this->api('/releases/latest', 'application/vnd.github.html+json');
            if (!is_wp_error($data)) {
                $tag        = isset($data['tag_name']) ? (string) $data['tag_name'] : '';
                $notes      = isset($data['body_html']) ? (string) $data['body_html'] : '';
                $date       = isset($data['published_at']) ? (string) $data['published_at'] : '';
                $asset_name = basename($this->file, '.php') . '.zip';
                $assets     = isset($data['assets']) && is_array($data['assets']) ? $data['assets'] : array();
                foreach ($assets as $item) {
                    if (isset($item['name'], $item['url'], $item['browser_download_url']) && $asset_name === $item['name']) {
                        $asset = $item;
                        break;
                    }
                }
            } elseif (404 === $data->get_error_data()) {
                // No releases: use the highest version tag.
                $tag = $this->highest_tag();
                if (is_wp_error($tag)) {
                    return $tag;
                }
            } else {
                return $data;
            }
            if ('' === $tag) {
                return new WP_Error('github_updater_no_tag', 'The latest GitHub release has no tag.');
            }

            // The plugin header at that tag gives the real version and the requirements.
            $main = $this->api(
                '/contents/' . rawurlencode(basename($this->file)) . '?ref=' . rawurlencode($tag),
                'application/vnd.github.raw+json'
            );
            if (is_wp_error($main)) {
                return $main;
            }
            $version = $this->header_value($main, 'Version');
            if ('' === $version) {
                return new WP_Error('github_updater_no_version', sprintf('No "Version:" header in %1$s at %2$s.', basename($this->file), $tag));
            }

            if ('' !== $this->token()) {
                // Downloaded through the API by download_private().
                $package = $asset ? $asset['url'] : 'https://api.github.com/repos/' . $repo . '/zipball/' . rawurlencode($tag);
            } else {
                $package = $asset ? $asset['browser_download_url'] : 'https://github.com/' . $repo . '/archive/refs/tags/' . rawurlencode($tag) . '.zip';
            }

            return array(
                'version'      => $version,
                'tag'          => $tag,
                'package'      => $package,
                'url'          => 'https://github.com/' . $repo . '/releases/tag/' . rawurlencode($tag),
                'notes'        => $notes,
                'published'    => $date,
                'requires'     => $this->header_value($main, 'Requires at least'),
                'requires_php' => $this->header_value($main, 'Requires PHP'),
                'tested'       => $this->header_value($main, 'Tested up to'),
            );
        }

        /**
         * Highest tag that looks like a version (v1.2.3 or 1.2.3).
         *
         * @return string|WP_Error
         */
        private function highest_tag()
        {
            $tags = $this->api('/tags?per_page=100');
            if (is_wp_error($tags)) {
                return $tags;
            }

            $best = '';
            foreach ($tags as $item) {
                $name = isset($item['name']) ? (string) $item['name'] : '';
                if (preg_match('/^v?\d+(?:\.\d+)*$/i', $name)
                    && ('' === $best || version_compare(ltrim($name, 'vV'), ltrim($best, 'vV'), '>'))) {
                    $best = $name;
                }
            }

            return '' !== $best ? $best : new WP_Error('github_updater_no_release', 'No GitHub release or version tag (like v1.2.3) found.');
        }

        /**
         * GET a GitHub API path of this repository.
         *
         * @param string $path   Path after /repos/OWNER/REPO.
         * @param string $accept Accept header.
         * @return array|string|WP_Error Decoded JSON, the raw body for raw media types,
         *                               or an error with the HTTP status as error data.
         */
        private function api($path, $accept = 'application/vnd.github+json')
        {
            $response = wp_remote_get(
                'https://api.github.com/repos/' . $this->repo() . $path,
                array(
                    'timeout' => 10,
                    'headers' => $this->request_headers($accept),
                )
            );
            if (is_wp_error($response)) {
                return $response;
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $body = (string) wp_remote_retrieve_body($response);
            if (200 !== $code) {
                $message = sprintf('GitHub API %1$s returned HTTP %2$d.', $path, $code);
                $json    = json_decode($body, true);
                if (is_array($json) && !empty($json['message'])) {
                    $message .= ' ' . $json['message'];
                }
                if (404 === $code && '' === $this->token()) {
                    $message .= ' Private repository? Define GITHUB_UPDATER_TOKEN in wp-config.php.';
                }
                return new WP_Error('github_updater_http', $message, $code);
            }
            if (false !== strpos($accept, '.raw')) {
                return $body;
            }

            $json = json_decode($body, true);
            return is_array($json) ? $json : new WP_Error('github_updater_json', sprintf('GitHub API %s returned invalid JSON.', $path));
        }

        /**
         * Headers for GitHub API requests.
         *
         * @param string $accept Accept header.
         * @return array
         */
        private function request_headers($accept)
        {
            $headers = array(
                'Accept'               => $accept,
                'X-GitHub-Api-Version' => '2022-11-28',
            );
            $token = $this->token();
            if ('' !== $token) {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            return $headers;
        }

        /**
         * Whether an uploaded package contains this plugin: the same main file name with the
         * same "Update URI", or with the same plugin name when the package has no Update URI.
         *
         * @param string $source Extracted folder of the package.
         * @return bool
         */
        private function is_this_plugin($source)
        {
            global $wp_filesystem;

            $main = trailingslashit($source) . basename($this->file);
            if (!$wp_filesystem->is_file($main)) {
                return false;
            }

            $contents = (string) $wp_filesystem->get_contents($main);
            $headers  = $this->headers();
            $uri      = $this->header_value($contents, 'Update URI');
            if ('' !== $uri) {
                return $this->normalize_uri($uri) === $this->normalize_uri($headers['UpdateURI']);
            }

            return '' !== $headers['Name'] && $this->header_value($contents, 'Plugin Name') === $headers['Name'];
        }

        /**
         * "Check again" on Dashboard > Updates skips the cache.
         *
         * @return bool
         */
        private function force_check()
        {
            global $pagenow;

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only skips a cache.
            return is_admin() && 'update-core.php' === $pagenow && !empty($_GET['force-check']) && current_user_can('update_plugins');
        }

        /**
         * "OWNER/REPO" from the "Update URI" header, or '' when it is not a GitHub URL.
         *
         * @return string
         */
        private function repo()
        {
            $headers = $this->headers();
            if (preg_match('#^https?://github\.com/([\w.-]+)/([\w.-]+?)(?:\.git)?/?$#i', trim($headers['UpdateURI']), $m)) {
                return $m[1] . '/' . $m[2];
            }

            return '';
        }

        /**
         * Slug for WordPress: the plugin folder name.
         *
         * @return string
         */
        private function slug()
        {
            $folder = dirname($this->basename);

            return '.' === $folder ? basename($this->basename, '.php') : $folder;
        }

        /**
         * GitHub token: constant GITHUB_UPDATER_TOKEN, filterable per plugin.
         *
         * @return string
         */
        private function token()
        {
            $token = defined('GITHUB_UPDATER_TOKEN') ? (string) constant('GITHUB_UPDATER_TOKEN') : '';

            return trim((string) apply_filters('github_updater_token', $token, $this->basename));
        }

        /**
         * Header values of the installed plugin.
         *
         * @return array
         */
        private function headers()
        {
            if (null === $this->headers) {
                $this->headers = get_file_data(
                    $this->file,
                    array(
                        'Name'        => 'Plugin Name',
                        'PluginURI'   => 'Plugin URI',
                        'Description' => 'Description',
                        'Author'      => 'Author',
                        'AuthorURI'   => 'Author URI',
                        'UpdateURI'   => 'Update URI',
                    )
                );
            }

            return $this->headers;
        }

        /**
         * Read one header from plugin file contents (same rules as get_file_data()).
         *
         * @param string $contents File contents.
         * @param string $name     Header name.
         * @return string
         */
        private function header_value($contents, $name)
        {
            $pattern = '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote($name, '/') . ':(.*)$/mi';
            if (preg_match($pattern, substr((string) $contents, 0, 8192), $m)) {
                return trim(preg_replace('/\s*(?:\*\/|\?>).*/', '', $m[1]));
            }

            return '';
        }

        /**
         * Compare-friendly form of a repository URL.
         *
         * @param string $uri URL.
         * @return string
         */
        private function normalize_uri($uri)
        {
            $uri = preg_replace('#^https?://(www\.)?#i', '', trim((string) $uri));

            return strtolower(untrailingslashit(preg_replace('#\.git/?$#i', '', $uri)));
        }

        /**
         * Write to debug.log when WP_DEBUG is on.
         *
         * @param string $message Message.
         */
        private function log($message)
        {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('[github-updater] ' . $this->basename . ': ' . $message);
            }
        }
    };
};
