<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\AssetMapper\AssetMapperInterface;

/**
 * Without these assets, the Stimulus controller cannot be loaded and an
 * application enabling it in controllers.json gets an error on every page.
 */
class AssetsTest extends FunctionalTestCase
{
    #[TestWith(['@calendar-bundle/dist/controllers/calendar_controller.js'])]
    #[TestWith(['@calendar-bundle/styles/calendar-core.css'])]
    public function testTheAssetsAreKnownToAssetMapper(string $path): void
    {
        $this->browser();
        $assetMapper = static::getContainer()->get(AssetMapperInterface::class);
        $this->assertInstanceOf(AssetMapperInterface::class, $assetMapper);

        $this->assertNotNull($assetMapper->getAsset($path));
    }
}
