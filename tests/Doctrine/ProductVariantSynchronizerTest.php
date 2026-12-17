<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Siganushka\ProductBundle\Entity\AbstractProductVariant;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;
use Siganushka\ProductBundle\Synchronizer\ProductVariantSynchronizer;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOption;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOptionValue;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductVariant;

class ProductVariantSynchronizerTest extends TestCase
{
    public function testCreateSingleDefaultVariantWithoutOptions(): void
    {
        $product = new TestProduct('T-Shirt');

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(1, $added);
        static::assertCount(0, $removed);
        static::assertSame(['default'], $this->codes($product->getVariants()));

        $default = $product->getVariants()->first();
        static::assertInstanceOf(TestProductVariant::class, $default);
        // 新建的变体默认未配置（禁用），由调用方决定是否启用
        static::assertFalse($default->isEnabled());
    }

    public function testReplaceDefaultVariantWhenOptionWithValuesIsAdded(): void
    {
        $product = new TestProduct('T-Shirt');
        $this->synchronize($product);

        $color = new TestProductOption('Color');
        $color->addValue(new TestProductOptionValue('red', 'Red'));
        $color->addValue(new TestProductOptionValue('blue', 'Blue'));
        $product->addOption($color);

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(2, $added);
        static::assertSame(['default'], $this->codes($removed));
        static::assertSame(['red', 'blue'], $this->codes($product->getVariants()));
        static::assertTrue($this->allDisabled($product));
    }

    public function testKeepDefaultVariantWhenOptionWithoutValuesIsAdded(): void
    {
        $product = new TestProduct('T-Shirt');
        $this->synchronize($product);
        $default = $this->variantOf($product, 'default');

        // 没有值的选项不参与笛卡尔积
        $product->addOption(new TestProductOption('Color'));

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(0, $added);
        static::assertCount(0, $removed);
        static::assertSame(['default'], $this->codes($product->getVariants()));
        static::assertSame(spl_object_id($default), spl_object_id($this->variantOf($product, 'default')));
    }

    public function testAddOptionMultipliesCombinations(): void
    {
        [$product] = $this->createProductWithOptions(colors: ['red', 'blue']);
        $this->synchronize($product);

        $size = new TestProductOption('Size');
        $size->addValue(new TestProductOptionValue('s', 'S'));
        $size->addValue(new TestProductOptionValue('m', 'M'));
        $product->addOption($size);

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(4, $added);
        static::assertSame(['red', 'blue'], $this->codes($removed));
        static::assertSame(['red-s', 'm-red', 'blue-s', 'blue-m'], $this->codes($product->getVariants()));
        static::assertTrue($this->allDisabled($product));
    }

    public function testAddValueOnlyCreatesMissingVariant(): void
    {
        [$product, $color] = $this->createProductWithOptions(colors: ['red', 'blue']);
        $this->synchronize($product);

        $red = $this->variantOf($product, 'red');
        $red->setPrice(100)->setStock(5)->setEnabled(true);

        $color->addValue(new TestProductOptionValue('green', 'Green'));

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(1, $added);
        static::assertCount(0, $removed);
        static::assertSame(['red', 'blue', 'green'], $this->codes($product->getVariants()));
        static::assertSame(spl_object_id($red), spl_object_id($this->variantOf($product, 'red')));
        static::assertSame(100, $red->getPrice());
        static::assertTrue($red->isEnabled());

        $green = $this->variantOf($product, 'green');
        static::assertFalse($green->isEnabled());
    }

    public function testKeepEnabledStateOfExistingVariants(): void
    {
        [$product] = $this->createProductWithOptions(colors: ['red', 'blue']);
        $this->synchronize($product);

        $red = $this->variantOf($product, 'red');
        $red->setPrice(100)->setEnabled(false);

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(0, $added);
        static::assertCount(0, $removed);
        static::assertFalse($red->isEnabled());
        static::assertSame(100, $red->getPrice());
    }

    public function testRemoveValueRemovesAffectedCombinations(): void
    {
        [$product, $color, $size] = $this->createProductWithOptions(colors: ['red', 'blue'], sizes: ['s', 'm']);
        $this->synchronize($product);

        $size->removeValue($this->valueOf($size, 's'));

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(0, $added);
        static::assertSame(['red-s', 'blue-s'], $this->codes($removed));
        static::assertSame(['m-red', 'blue-m'], $this->codes($product->getVariants()));
    }

    public function testRemoveOptionFallsBackToRemainingOptions(): void
    {
        [$product, , $size] = $this->createProductWithOptions(colors: ['red', 'blue'], sizes: ['s', 'm']);
        $this->synchronize($product);

        $product->removeOption($size);

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(2, $added);
        static::assertSame(['red-s', 'm-red', 'blue-s', 'blue-m'], $this->codes($removed));
        static::assertSame(['red', 'blue'], $this->codes($product->getVariants()));
        static::assertTrue($this->allDisabled($product));
    }

    public function testRemoveAllValuesFallsBackToDefaultVariant(): void
    {
        [$product, $color] = $this->createProductWithOptions(colors: ['red', 'blue']);
        $this->synchronize($product);

        $color->removeValue($this->valueOf($color, 'red'));
        $color->removeValue($this->valueOf($color, 'blue'));

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(1, $added);
        static::assertSame(['red', 'blue'], $this->codes($removed));
        static::assertSame(['default'], $this->codes($product->getVariants()));

        $default = $product->getVariants()->first();
        static::assertInstanceOf(TestProductVariant::class, $default);
        // 新建的变体默认未配置（禁用），由调用方决定是否启用
        static::assertFalse($default->isEnabled());
    }

    public function testSynchronizeIsIdempotent(): void
    {
        [$product] = $this->createProductWithOptions(colors: ['red', 'blue'], sizes: ['s', 'm']);
        $this->synchronize($product);
        $variants = $product->getVariants()->toArray();

        [$added, $removed] = $this->synchronize($product);

        static::assertCount(0, $added);
        static::assertCount(0, $removed);
        static::assertSame(
            array_map(static fn (TestProductVariant $variant) => spl_object_id($variant), $variants),
            array_map(static fn (TestProductVariant $variant) => spl_object_id($variant), $product->getVariants()->toArray())
        );
    }

    public function testSynchronizeUpdatesVariantNamesWhenOptionsReordered(): void
    {
        [$product, $color, $size] = $this->createProductWithOptions(colors: ['red', 'blue'], sizes: ['s', 'm']);
        $this->synchronize($product);

        static::assertSame(['Red/S', 'Red/M', 'Blue/S', 'Blue/M'], array_map(
            static fn (AbstractProductVariant $variant) => $variant->getName(),
            $product->getVariants()->toArray()
        ));

        // 调整选项顺序为 [Size, Color]，复用已有变体但同步更新名称与顺序
        [$added, $removed] = $this->createSynchronizer()->synchronize($product, [$size, $color]);

        static::assertCount(0, $added);
        static::assertCount(0, $removed);
        static::assertSame(['S/Red', 'S/Blue', 'M/Red', 'M/Blue'], array_map(
            static fn (AbstractProductVariant $variant) => $variant->getName(),
            $product->getVariants()->toArray()
        ));
    }

    /**
     * @return array{array<int, AbstractProductVariant>, array<int, AbstractProductVariant>}
     */
    private function synchronize(TestProduct $product): array
    {
        return $this->createSynchronizer()->synchronize($product, $product->getOptions());
    }

    private function createSynchronizer(): ProductVariantSynchronizer
    {
        $repository = $this->createMock(ProductVariantRepository::class);
        $repository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProductVariant(...$args)
        );

        return new ProductVariantSynchronizer($repository);
    }

    /**
     * @param list<string> $colors
     * @param list<string> $sizes
     *
     * @return array{TestProduct, TestProductOption, TestProductOption}
     */
    private function createProductWithOptions(array $colors, array $sizes = []): array
    {
        $color = new TestProductOption('Color');
        foreach ($colors as $code) {
            $color->addValue(new TestProductOptionValue($code, ucfirst($code)));
        }

        $size = new TestProductOption('Size');
        foreach ($sizes as $code) {
            $size->addValue(new TestProductOptionValue($code, strtoupper($code)));
        }

        $product = new TestProduct('T-Shirt');
        $product->addOption($color);
        if ($sizes) {
            $product->addOption($size);
        }

        return [$product, $color, $size];
    }

    /**
     * @param iterable<int, AbstractProductVariant> $variants
     *
     * @return list<string>
     */
    private function codes(iterable $variants): array
    {
        $codes = [];
        foreach ($variants as $variant) {
            $codes[] = $variant->getCode();
        }

        return $codes;
    }

    private function allDisabled(TestProduct $product): bool
    {
        foreach ($product->getVariants() as $variant) {
            if ($variant->isEnabled()) {
                return false;
            }
        }

        return true;
    }

    private function variantOf(TestProduct $product, string $code): TestProductVariant
    {
        foreach ($product->getVariants() as $variant) {
            if ($code === $variant->getCode()) {
                return $variant;
            }
        }

        static::fail(\sprintf('Variant "%s" not found.', $code));
    }

    private function valueOf(TestProductOption $option, string $code): TestProductOptionValue
    {
        foreach ($option->getValues() as $value) {
            if ($code === $value->getCode()) {
                return $value;
            }
        }

        static::fail(\sprintf('Option value "%s" not found.', $code));
    }
}
