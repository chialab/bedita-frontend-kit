<?php
declare(strict_types=1);

namespace Chialab\FrontendKit\Test\TestCase\View\Helper;

use BEdita\Core\Model\Entity\Media;
use BEdita\Core\Model\Entity\ObjectEntity;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use Chialab\FrontendKit\View\Helper\PlaceholdersHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * {@see \Chialab\FrontendKit\View\Helper\PlaceholdersHelper} Test Case
 */
#[CoversClass(PlaceholdersHelper::class)]
class PlaceholdersHelperTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Chialab/FrontendKit.ObjectTypes',
        'plugin.BEdita/Core.PropertyTypes',
        'plugin.Chialab/FrontendKit.Properties',
        'plugin.Chialab/FrontendKit.Relations',
        'plugin.Chialab/FrontendKit.RelationTypes',
        'plugin.Chialab/FrontendKit.Objects',
        'plugin.Chialab/FrontendKit.Users',
        'plugin.Chialab/FrontendKit.Media',
        'plugin.Chialab/FrontendKit.Streams',
    ];

    /**
     * Test subject
     *
     * @var \Chialab\FrontendKit\View\Helper\PlaceholdersHelper
     */
    public $Placeholders;

    /**
     * Test object
     *
     * @var \BEdita\Core\Model\Entity\ObjectEntity
     */
    public $object;

    /**
     * Test media
     *
     * @var \BEdita\Core\Model\Entity\Media
     */
    public $image1;

    /**
     * Test media
     *
     * @var \BEdita\Core\Model\Entity\Media
     */
    public $image2;

    /**
     * setUp method
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $view = new View();
        $this->Placeholders = new PlaceholdersHelper($view);

        $this->image1 = new Media([
            'id' => 2,
            'type' => 'images',
            'title' => 'image1',
            'relation' => [
                'params' => [
                    'body' => [[
                        'offset' => 15,
                        'length' => 25,
                    ]],
                ],
            ],
        ]);

        $this->image2 = new Media([
            'id' => 3,
            'type' => 'images',
            'title' => 'image2',
            'relation' => [
                'params' => [
                    'body' => [[
                        'offset' => 44,
                        'length' => 25,
                        'params' => '{"class":"test"}',
                    ]],
                ],
            ],
        ]);

        $this->object = new ObjectEntity([
            'id' => 1,
            'type' => 'objects',
            'body' => '<p>Hello World <!-- BE-PLACEHOLDER.2 --></p><!-- BE-PLACEHOLDER.3.eyJjbGFzcyI6InRlc3QifQ== -->',
            'placeholder' => [$this->image1, $this->image2],
        ]);
    }

    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->Placeholders, $this->object, $this->image1, $this->image2);

        parent::tearDown();
    }

    /**
     * Test {@see PlaceholdersHelper::getTemplatePaths()}.
     *
     * @return void
     */
    public function testGetTemplatePaths()
    {
        $this->assertSame([
            'Placeholders/images',
            'Placeholders/media',
            'Placeholders/objects',
        ], $this->Placeholders->getTemplatePaths($this->object, 'body', $this->image1));
    }

    /**
     * Test {@see PlaceholdersHelper::getTemplate()}.
     *
     * @return void
     */
    public function testGetTemplate()
    {
        $this->assertSame('Placeholders/media', $this->Placeholders->getTemplate($this->object, 'body', $this->image1));
    }

    /**
     * Test {@see PlaceholdersHelper::defaultTemplater()}.
     *
     * @return void
     */
    public function testDefaultTemplater()
    {
        $contents = $this->Placeholders::defaultTemplater($this->object, 'body', [$this->image1, $this->image2], fn($entity, $params) => sprintf('%s %s', $entity->title, $params ?: ''));
        $this->assertSame('<p>Hello World image1 </p>image2 {"class":"test"}', $contents);
    }

    /**
     * Test {@see PlaceholdersHelper::template()}.
     *
     * @return void
     */
    public function testTemplate()
    {
        $contents = $this->Placeholders->template($this->object, 'body');
        $this->assertSame('<p>Hello World image1</p>image2', $contents);
    }

    /**
     * Data provider for {@see PlaceholdersHelperTest::testDecodeParams()}.
     *
     * @return array<string, array{mixed, array}>
     */
    public static function decodeParamsProvider(): array
    {
        return [
            'null' => [null, []],
            'empty string' => ['', []],
            'json object' => ['{"href":"https://example.com/","target":"_blank"}', ['href' => 'https://example.com/', 'target' => '_blank']],
            'json scalar' => ['"undefined"', []],
            'invalid json' => ['undefined', []],
            'array' => [['class' => 'test'], ['class' => 'test']],
        ];
    }

    /**
     * Test {@see PlaceholdersHelper::decodeParams()}.
     *
     * @param mixed $params Params to decode.
     * @param array $expected Expected result.
     * @return void
     */
    #[DataProvider('decodeParamsProvider')]
    public function testDecodeParams(mixed $params, array $expected): void
    {
        $this->assertSame($expected, PlaceholdersHelper::decodeParams($params));
    }

    /**
     * Test {@see PlaceholdersHelper::template()} passes params to elements as they are by default.
     *
     * @return void
     */
    public function testTemplateRawParams(): void
    {
        $this->Placeholders->setConfig('template', fn(): string => 'Placeholders/params');
        $contents = $this->Placeholders->template($this->object, 'body');
        $this->assertSame("<p>Hello World image1 NULL</p>image2 '{\"class\":\"test\"}'", $contents);
    }

    /**
     * Test {@see PlaceholdersHelper::template()} with `decodeParams` enabled.
     *
     * @return void
     */
    public function testTemplateDecodeParams(): void
    {
        $this->Placeholders->setConfig([
            'template' => fn(): string => 'Placeholders/params',
            'decodeParams' => true,
        ]);
        $contents = $this->Placeholders->template($this->object, 'body');
        $this->assertSame("<p>Hello World image1 array (\n)</p>image2 array (\n  'class' => 'test',\n)", $contents);
    }
}
