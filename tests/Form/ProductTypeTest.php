<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Form;

use Siganushka\MediaBundle\Form\DataTransformer\MediaToReferenceTransformer;
use Siganushka\MediaBundle\Form\Extension\RuleTypeExtension;
use Siganushka\MediaBundle\Form\Type\MediaType;
use Siganushka\MediaBundle\Rule;
use Siganushka\MediaBundle\RuleRegistry;
use Siganushka\ProductBundle\Form\DataTransformer\ProductOptionValuesToStringTransformer;
use Siganushka\ProductBundle\Form\ProductOptionType;
use Siganushka\ProductBundle\Form\ProductType;
use Siganushka\ProductBundle\Form\ProductVariantType;
use Siganushka\ProductBundle\Form\Type\ProductOptionCollectionType;
use Siganushka\ProductBundle\Form\Type\ProductOptionValuesTextType;
use Siganushka\ProductBundle\Form\Type\ProductVariantCollectionType;
use Siganushka\ProductBundle\Model\ProductVariantChoice;
use Siganushka\ProductBundle\Repository\ProductOptionRepository;
use Siganushka\ProductBundle\Repository\ProductOptionValueRepository;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;
use Siganushka\ProductBundle\Synchronizer\ProductVariantSynchronizer;
use Siganushka\ProductBundle\Tests\Fixtures\TestMedia;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOption;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOptionValue;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductVariant;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Validation;

class ProductTypeTest extends TypeTestCase
{
    public function testBuildForm(): void
    {
        $form = $this->factory->create(ProductType::class);

        static::assertSame(
            ['img', 'name', 'summary', 'options', 'variants', 'minLimit', 'maxLimit'],
            array_keys($form->createView()->children)
        );

        static::assertInstanceOf(TestProduct::class, $form->getData());
        /** @var \Doctrine\Common\Collections\Collection<int, TestProductVariant> $variants */
        $variants = $form->get('variants')->getData();
        static::assertCount(1, $variants);

        $variant = $variants->first();
        static::assertInstanceOf(TestProductVariant::class, $variant);
        static::assertSame('default', $variant->getCode());
        // 单变体没有启用开关，表单创建时补出的行默认启用
        static::assertTrue($variant->isEnabled());
    }

    public function testSubmitWithoutOptions(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'summary' => 'A simple T-Shirt.',
            'options' => [],
            // 无 options 时 variants 只有一条默认记录，单变体没有启用开关，提交后默认启用
            'variants' => [['price' => '100', 'stock' => '5']],
            'minLimit' => '1',
            'maxLimit' => '10',
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        /** @var TestProduct $product */
        $product = $form->getData();
        static::assertSame('T-Shirt', $product->getName());
        static::assertSame('A simple T-Shirt.', $product->getSummary());
        static::assertSame(1, $product->getMinLimit());
        static::assertSame(10, $product->getMaxLimit());
        static::assertInstanceOf(TestMedia::class, $product->getImg());
        static::assertSame('media-hash', $product->getImg()->getHash());

        static::assertCount(1, $product->getVariants());

        /** @var TestProductVariant $variant */
        $variant = $product->getVariants()->first();
        static::assertSame('default', $variant->getCode());
        static::assertSame(100, $variant->getPrice());
        static::assertSame(5, $variant->getStock());
        static::assertTrue($variant->isEnabled());
        static::assertSame($product, $variant->getProduct());
    }

    public function testSubmitWithOptionsRebuildsVariants(): void
    {
        $product = $this->createProductWithColorOption();
        $form = $this->factory->create(ProductType::class, $product);

        // 创建表单时已按「颜色」生成 2 条 SKU
        static::assertCount(2, $product->getVariants());
        $previousVariants = $product->getVariants()->toArray();

        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => 'Red,Blue']],
            'variants' => [
                ['price' => '100', 'stock' => '10', 'enabled' => '1'],
                ['price' => '200', 'stock' => '20', 'enabled' => '1'],
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        /** @var TestProduct $product */
        $product = $form->getData();
        static::assertCount(2, $product->getVariants());

        // 重新索引，键必须从 0 连续递增
        static::assertSame([0, 1], array_keys($product->getVariants()->toArray()));
        static::assertSame(['red', 'blue'], array_map(
            static fn (TestProductVariant $variant) => $variant->getCode(),
            $product->getVariants()->toArray()
        ));

        $currentVariants = $product->getVariants()->toArray();

        // 相同 code 的 SKU 复用原对象，而不是重新创建
        static::assertSame(spl_object_id($previousVariants[0]), spl_object_id($currentVariants[0]));
        static::assertSame(spl_object_id($previousVariants[1]), spl_object_id($currentVariants[1]));

        static::assertSame([100, 200], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $currentVariants
        ));
        static::assertTrue($currentVariants[0]->isEnabled());
        static::assertTrue($currentVariants[1]->isEnabled());
    }

    public function testSubmitWithChangedOptionsCreatesAndRemovesVariants(): void
    {
        $product = $this->createProductWithColorOption();
        $form = $this->factory->create(ProductType::class, $product);
        $previousVariants = $product->getVariants()->toArray();

        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => 'Red,Blue,Green']],
            'variants' => [
                ['price' => '100', 'stock' => '10', 'enabled' => '1'],
                ['price' => '200', 'stock' => '20', 'enabled' => '1'],
                ['price' => '300', 'stock' => '30', 'enabled' => '1'],
                // 非法键会被 ProductType 主动移除
                ['price' => '999', 'stock' => '99', 'enabled' => '1'],
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        /** @var TestProduct $product */
        $product = $form->getData();
        static::assertCount(3, $product->getVariants());
        static::assertSame([0, 1, 2], array_keys($product->getVariants()->toArray()));

        $currentVariants = $product->getVariants()->toArray();
        static::assertSame(['Red', 'Blue', 'Green'], array_map(
            static fn (TestProductVariant $variant) => $variant->getName(),
            $currentVariants
        ));
        static::assertSame([100, 200, 300], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $currentVariants
        ));

        // 已有的 Red / Blue 复用，新增的 Green 创建新对象
        static::assertSame(spl_object_id($previousVariants[0]), spl_object_id($currentVariants[0]));
        static::assertSame(spl_object_id($previousVariants[1]), spl_object_id($currentVariants[1]));
        static::assertNotContains(
            spl_object_id($currentVariants[2]),
            array_map(spl_object_id(...), $previousVariants)
        );

        // 提交阶段补出的变体未配置，启用状态以提交数据为准
        static::assertTrue($currentVariants[2]->isEnabled());
    }

    public function testBuildFormReconcilesVariantsWithOptions(): void
    {
        $product = $this->createProductWithColorOption();

        // 历史数据：缺少 red，blue 顺序错乱，且存在已不存在的 green
        $blue = new TestProductVariant(ProductVariantChoice::create(new TestProductOptionValue('blue', 'Blue')));
        $blue->setPrice(200);
        $green = new TestProductVariant(ProductVariantChoice::create(new TestProductOptionValue('green', 'Green')));
        $green->setPrice(300);

        $product->addVariant($blue);
        $product->addVariant($green);

        $this->factory->create(ProductType::class, $product);

        $variants = $product->getVariants()->toArray();
        static::assertSame([0, 1], array_keys($variants));
        static::assertSame(['red', 'blue'], array_map(
            static fn (TestProductVariant $variant) => $variant->getCode(),
            $variants
        ));
        static::assertSame([null, 200], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $variants
        ));

        // 已存在的 blue 复用原对象
        static::assertSame(spl_object_id($blue), spl_object_id($variants[1]));
    }

    public function testSubmitWithMultipleOptionsGeneratesCartesianVariants(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [
                ['name' => 'Color', 'values' => 'Red,Blue'],
                ['name' => 'Size', 'values' => 'S,M'],
            ],
            'variants' => [
                ['price' => '100', 'stock' => '1', 'enabled' => '1'],
                ['price' => '200', 'stock' => '2', 'enabled' => '1'],
                ['price' => '300', 'stock' => '3', 'enabled' => '1'],
                ['price' => '400', 'stock' => '4', 'enabled' => '1'],
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        /** @var TestProduct $product */
        $product = $form->getData();

        static::assertCount(4, $product->getVariants());

        $variants = $product->getVariants()->toArray();
        static::assertSame(['Red/S', 'Red/M', 'Blue/S', 'Blue/M'], array_map(
            static fn (TestProductVariant $variant) => $variant->getName(),
            $variants
        ));
        static::assertSame([100, 200, 300, 400], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $variants
        ));
    }

    public function testPartialSubmitWithOptionsOnlyRebuildsVariants(): void
    {
        $product = $this->createProductWithColorOption();
        $product->setImg((new TestMedia())->setHash('media-hash'));

        $form = $this->factory->create(ProductType::class, $product);

        $variants = $product->getVariants()->toArray();
        $variants[0]->setPrice(100)->setEnabled(true);
        $variants[1]->setPrice(200)->setEnabled(true);

        // 模拟 PATCH：只提交 options，variants 未提交
        $form->submit(['options' => [['name' => 'Color', 'values' => 'Red']]], false);

        static::assertTrue($form->isValid());

        $currentVariants = $product->getVariants()->toArray();
        static::assertCount(1, $currentVariants);
        static::assertSame('red', $currentVariants[0]->getCode());
        static::assertSame(100, $currentVariants[0]->getPrice());
    }

    public function testSubmitWithMoreOptionValuesThanVariantRows(): void
    {
        $product = $this->createProductWithColorOption();
        $product->setImg((new TestMedia())->setHash('media-hash'));

        $form = $this->factory->create(ProductType::class, $product);

        $previousVariants = $product->getVariants()->toArray();
        $previousVariants[0]->setPrice(100)->setEnabled(true);
        $previousVariants[1]->setPrice(200)->setEnabled(true);

        // 页面只渲染了 2 行（Red/Blue），但 options 提交后新增了 Green
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => 'Red,Blue,Green']],
            'variants' => [
                ['price' => '110', 'stock' => '1', 'enabled' => '1'],
                ['price' => '220', 'stock' => '2', 'enabled' => '1'],
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        /** @var TestProduct $product */
        $product = $form->getData();

        // variants 数量与顺序必须等于 options 组合，缺失的组合自动补足
        $variants = $product->getVariants()->toArray();
        static::assertSame([0, 1, 2], array_keys($variants));
        static::assertSame(['Red', 'Blue', 'Green'], array_map(
            static fn (TestProductVariant $variant) => $variant->getName(),
            $variants
        ));
        static::assertSame([110, 220, null], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $variants
        ));

        // 未提交的 Green 行按未勾选处理（浏览器不会提交未勾选的复选框）
        static::assertFalse($variants[2]->isEnabled());

        // 已渲染的行复用原对象
        static::assertSame(spl_object_id($previousVariants[0]), spl_object_id($variants[0]));
        static::assertSame(spl_object_id($previousVariants[1]), spl_object_id($variants[1]));
    }

    public function testSubmitWithoutRequiredFieldsIsInvalid(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => null,
            'name' => null,
            'options' => [],
            'variants' => [
                ['price' => null, 'stock' => null],
            ],
        ]);

        static::assertFalse($form->isValid());
        static::assertGreaterThan(0, $form->get('img')->getErrors()->count());
        static::assertGreaterThan(0, $form->get('name')->getErrors()->count());
    }

    public function testSubmitWithoutEnabledVariantsIsInvalid(): void
    {
        $product = $this->createProductWithColorOption();
        $form = $this->factory->create(ProductType::class, $product);

        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => 'Red,Blue']],
            // 未提交 enabled，复选框默认为 false
            'variants' => [
                ['price' => '100', 'stock' => '10'],
                ['price' => '200', 'stock' => '20'],
            ],
        ]);

        static::assertFalse($form->isValid());

        $messages = array_map(
            static fn (FormError $error) => $error->getMessage(),
            iterator_to_array($form->get('variants')->getErrors())
        );

        static::assertContains('At least one product variant has to be enabled.', $messages);
    }

    public function testSubmitWithMalformedVariantsPayload(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [],
            // variants 非数组时跳过过滤逻辑，交给 CollectionType 产生转换失败
            'variants' => 'invalid',
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertFalse($form->get('variants')->isSynchronized());
        static::assertFalse($form->isValid());
    }

    public function testSubmitWithMalformedVariantItem(): void
    {
        $product = $this->createProductWithColorOption();
        $form = $this->factory->create(ProductType::class, $product);

        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => 'Red,Blue']],
            'variants' => [
                ['price' => '100', 'stock' => '10', 'enabled' => '1'],
                // 单行非数组时保留原样，由 CollectionType 产生转换失败
                'invalid',
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertFalse($form->get('variants')->get('1')->isSynchronized());
        static::assertFalse($form->isValid());
    }

    public function testBuildFormTwiceDoesNotDuplicateVariants(): void
    {
        $product = $this->createProductWithColorOption();

        $this->factory->create(ProductType::class, $product);
        $this->factory->create(ProductType::class, $product);

        static::assertCount(2, $product->getVariants());
    }

    public function testPartialSubmitKeepsVariants(): void
    {
        $product = $this->createProductWithColorOption();
        $product->setImg((new TestMedia())->setHash('media-hash'));

        $form = $this->factory->create(ProductType::class, $product);

        $variants = $product->getVariants()->toArray();
        $variants[0]->setPrice(100)->setStock(10)->setEnabled(true);
        $variants[1]->setPrice(200)->setStock(20)->setEnabled(true);

        // 模拟 PATCH：clearMissing=false，只提交 name
        $form->submit(['name' => 'Updated'], false);

        static::assertTrue($form->isValid());
        static::assertSame('Updated', $product->getName());
        static::assertCount(2, $product->getVariants());
        static::assertSame([100, 200], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $product->getVariants()->toArray()
        ));
    }

    public function testPartialVariantSubmitKeepsMissingFields(): void
    {
        $product = $this->createProductWithColorOption();
        $product->setImg((new TestMedia())->setHash('media-hash'));

        $form = $this->factory->create(ProductType::class, $product);

        $variants = $product->getVariants()->toArray();
        $variants[0]->setPrice(100)->setStock(10)->setEnabled(true);
        $variants[1]->setPrice(200)->setStock(20)->setEnabled(true);

        // 模拟 PATCH：只提交 price，stock/enabled 应保留
        $form->submit(['variants' => [['price' => '150'], ['price' => '250']]], false);

        static::assertTrue($form->isValid());

        $currentVariants = $product->getVariants()->toArray();
        static::assertSame([150, 250], array_map(
            static fn (TestProductVariant $variant) => $variant->getPrice(),
            $currentVariants
        ));
        static::assertSame([10, 20], array_map(
            static fn (TestProductVariant $variant) => $variant->getStock(),
            $currentVariants
        ));
        static::assertTrue($currentVariants[0]->isEnabled());
        static::assertTrue($currentVariants[1]->isEnabled());
    }

    public function testSubmitWithoutOptionsAfterHavingOptionsFallsBackToDefaultVariant(): void
    {
        $product = $this->createProductWithColorOption();
        $product->setImg((new TestMedia())->setHash('media-hash'));

        $form = $this->factory->create(ProductType::class, $product);

        $variants = $product->getVariants()->toArray();
        $variants[0]->setPrice(100)->setEnabled(true);
        $variants[1]->setPrice(200)->setEnabled(true);

        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [],
            'variants' => [['price' => '300', 'stock' => '5']],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());

        $currentVariants = $product->getVariants()->toArray();
        static::assertCount(1, $currentVariants);
        static::assertSame('default', $currentVariants[0]->getCode());
        static::assertSame(300, $currentVariants[0]->getPrice());
    }

    public function testSubmitWithOptionWithoutValuesIsInvalid(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [['name' => 'Color', 'values' => '']],
            'variants' => [['price' => '100', 'stock' => '5']],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertFalse($form->isValid());
        static::assertGreaterThan(
            0,
            $form->get('options')->get('0')->get('values')->getErrors()->count()
        );
    }

    public function testSubmitWithInvalidMaxLimitWithoutMinLimitIsInvalid(): void
    {
        $form = $this->factory->create(ProductType::class);
        $form->submit([
            'img' => 'media-hash',
            'name' => 'T-Shirt',
            'options' => [],
            'variants' => [['price' => '100', 'stock' => '5']],
            'minLimit' => null,
            'maxLimit' => '0',
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertFalse($form->isValid());
        static::assertGreaterThan(0, $form->get('maxLimit')->getErrors()->count());
    }

    public function testSubmitWithValidationGroupsDisabledSkipsChildValidation(): void
    {
        $form = $this->factory->create(ProductType::class, null, ['validation_groups' => false]);
        $form->submit([
            'options' => [['name' => 'Color', 'values' => 'Red,Blue']],
            'variants' => [
                ['enabled' => '1', 'price' => null, 'stock' => '-5'],
            ],
        ]);

        static::assertTrue($form->isSynchronized());
        static::assertTrue($form->isValid());
    }

    protected function getTypes(): array
    {
        $productRepository = $this->createMock(ProductRepository::class);
        $productRepository->method('getClassName')->willReturn(TestProduct::class);
        $productRepository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProduct(...$args)
        );

        $variantRepository = $this->createMock(ProductVariantRepository::class);
        $variantRepository->method('getClassName')->willReturn(TestProductVariant::class);
        $variantRepository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProductVariant(...$args)
        );

        $optionRepository = $this->createMock(ProductOptionRepository::class);
        $optionRepository->method('getClassName')->willReturn(TestProductOption::class);
        $optionRepository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProductOption(...$args)
        );

        $optionValueRepository = $this->createMock(ProductOptionValueRepository::class);
        $optionValueRepository->method('getClassName')->willReturn(TestProductOptionValue::class);
        $optionValueRepository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProductOptionValue(...$args)
        );

        $mediaTransformer = $this->createMock(MediaToReferenceTransformer::class);
        $mediaTransformer->method('transform')->willReturnCallback(
            static fn (?TestMedia $media) => $media?->getHash()
        );
        $mediaTransformer->method('reverseTransform')->willReturnCallback(
            static fn (?string $hash) => null !== $hash && '' !== $hash ? (new TestMedia())->setHash($hash) : null
        );

        return [
            new ProductType($productRepository, new ProductVariantSynchronizer($variantRepository)),
            new ProductOptionCollectionType(),
            new ProductOptionType($optionRepository),
            new ProductOptionValuesTextType(new ProductOptionValuesToStringTransformer($optionValueRepository)),
            new ProductVariantCollectionType(),
            new ProductVariantType($variantRepository),
            new MediaType($mediaTransformer),
        ];
    }

    protected function getExtensions(): array
    {
        return [
            new ValidatorExtension(Validation::createValidator()),
        ];
    }

    protected function getTypeExtensions(): array
    {
        $registry = $this->createMock(RuleRegistry::class);
        $registry->method('get')
            ->willReturnCallback(static fn (string $alias) => new Rule($alias))
        ;

        return [
            new RuleTypeExtension($registry),
        ];
    }

    private function createProductWithColorOption(): TestProduct
    {
        $po = new TestProductOption('Color');
        $po->addValue(new TestProductOptionValue('red', 'Red'));
        $po->addValue(new TestProductOptionValue('blue', 'Blue'));

        $product = new TestProduct('T-Shirt');
        $product->addOption($po);

        return $product;
    }
}
