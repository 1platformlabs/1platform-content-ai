<?php

namespace ContAI\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WP_Mock;

/** #270: ads.txt lines the plugin did not write survive every save. */
class AdsTxtPreservationTest extends TestCase {

    private const FOREIGN = "ezoic.ai, 1234abcd, DIRECT\nappnexus.com, 1234, RESELLER, f5ab79cb980f11d1";
    private const LEGACY = 'google.com, pub-111, DIRECT, f08c47fec0942fa0';
    private const BLOCK = "# BEGIN One Platform\ngoogle.com, pub-222, DIRECT, f08c47fec0942fa0\n# END One Platform\n";

    private array $options = [];
    private $filesystem;

    public function setUp(): void {
        parent::setUp();
        WP_Mock::setUp();
        require_once __DIR__ . '/../../../includes/admin/admin-adsense-injector.php';
        if (!defined('FS_CHMOD_FILE')) {
            define('FS_CHMOD_FILE', 0644);
        }
        $this->filesystem = new class {
            public ?string $file = null;
            public function exists($path) { return $this->file !== null; }
            public function get_contents($path) { return $this->file; }
            public function put_contents($path, $content, $mode) { $this->file = $content; }
            public function delete($path) { $this->file = null; }
        };
        $GLOBALS['wp_filesystem'] = $this->filesystem;
        WP_Mock::userFunction('WP_Filesystem');
        WP_Mock::userFunction('get_option')->andReturnUsing(
            fn($name, $default = false) => $this->options[$name] ?? $default
        );
        WP_Mock::userFunction('update_option')->andReturnUsing(
            function ($name, $value) { $this->options[$name] = $value; return true; }
        );
    }

    public function tearDown(): void {
        unset($GLOBALS['wp_filesystem']);
        WP_Mock::tearDown();
        parent::tearDown();
    }

    private function save(string $publishers): void {
        $old = $this->options['contai_adsense_publishers'] ?? '';
        $this->options['contai_adsense_publishers'] = $publishers;
        if (function_exists('contai_remember_adsense_publishers')) {
            contai_remember_adsense_publishers($old);
        }
        contai_generate_adsense_ads();
    }

    public function test_saving_keeps_the_lines_of_other_networks(): void {
        $this->filesystem->file = self::FOREIGN;

        $this->save('pub-222');

        $this->assertSame(self::FOREIGN . "\n" . self::BLOCK, $this->filesystem->file);
    }

    public function test_saving_twice_does_not_duplicate_the_block(): void {
        $this->filesystem->file = self::FOREIGN;

        $this->save('pub-222');
        $this->save('pub-222');

        $this->assertSame(self::FOREIGN . "\n" . self::BLOCK, $this->filesystem->file);
    }

    public function test_emptying_the_list_removes_only_the_plugin_block(): void {
        $this->filesystem->file = self::FOREIGN . "\n" . self::BLOCK;

        $this->save('');

        $this->assertSame(self::FOREIGN . "\n", $this->filesystem->file);
    }

    public function test_emptying_the_list_deletes_a_file_that_was_only_ours(): void {
        $this->filesystem->file = self::BLOCK;

        $this->save('');

        $this->assertNull($this->filesystem->file);
    }

    public function test_an_empty_list_leaves_a_file_of_others_untouched(): void {
        $this->filesystem->file = self::FOREIGN;

        $this->save('');

        $this->assertSame(self::FOREIGN, $this->filesystem->file);
    }

    public function test_a_line_written_before_the_block_existed_is_replaced(): void {
        $this->options['contai_adsense_publishers'] = 'pub-111';
        $this->filesystem->file = self::LEGACY . "\nezoic.ai, 1234abcd, DIRECT";

        $this->save('pub-222');

        $this->assertSame("ezoic.ai, 1234abcd, DIRECT\n" . self::BLOCK, $this->filesystem->file);
    }

    public function test_another_google_seller_the_plugin_never_managed_is_kept(): void {
        $other = 'google.com, pub-999, DIRECT, f08c47fec0942fa0';
        $this->filesystem->file = $other;

        $this->save('pub-222');

        $this->assertSame($other . "\n" . self::BLOCK, $this->filesystem->file);
    }
}
