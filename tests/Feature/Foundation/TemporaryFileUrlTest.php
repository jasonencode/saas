<?php

namespace Tests\Feature\Foundation;

use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TemporaryFileUrlTest extends TestCase
{
    public static function signingResults(): array
    {
        return [
            'false' => [false, null],
            'empty string' => ['', null],
            'valid url' => ['https://files.example.test/signed', 'https://files.example.test/signed'],
        ];
    }

    #[DataProvider('signingResults')]
    public function test_signature_result_is_url_or_null(mixed $signed, ?string $expected): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('providesTemporaryUrls')->once()->andReturnTrue();
        $disk->shouldReceive('temporaryUrl')->once()->andReturn($signed);
        Storage::shouldReceive('disk')->once()->with('private-test')->andReturn($disk);

        $this->assertSame($expected, temporary_file_url('identity/front.jpg', disk: 'private-test'));
    }

    public function test_unsupported_disk_never_returns_permanent_url(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('providesTemporaryUrls')->once()->andReturnFalse();
        $disk->shouldNotReceive('url');
        Storage::shouldReceive('disk')->once()->with('private-test')->andReturn($disk);

        $this->assertNull(temporary_file_url('identity/front.jpg', disk: 'private-test'));
    }
}
