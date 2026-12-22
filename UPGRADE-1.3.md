# 从 1.2 升级到 1.3

## 实体

- `Entity\Product`、`Entity\ProductOption`、`Entity\ProductOptionValue`、`Entity\ProductVariant` 全部改为映射超类（`Abstract*`）

  组件不再提供可直接使用的实体，需要项目自行继承（四者需同时继承，关联关系才能正常解析）：

  ```php
  // ./src/Entity/Product.php

  namespace App\Entity;

  use Doctrine\ORM\Mapping as ORM;
  use Siganushka\ProductBundle\Entity\AbstractProduct;
  use Siganushka\ProductBundle\Repository\ProductRepository;

  #[ORM\Entity(repositoryClass: ProductRepository::class)]
  class Product extends AbstractProduct
  {
  }
  ```

  ```php
  // ./src/Entity/ProductOption.php

  namespace App\Entity;

  use Doctrine\ORM\Mapping as ORM;
  use Siganushka\ProductBundle\Entity\AbstractProductOption;
  use Siganushka\ProductBundle\Repository\ProductOptionRepository;

  #[ORM\Entity(repositoryClass: ProductOptionRepository::class)]
  class ProductOption extends AbstractProductOption
  {
  }
  ```

  ```php
  // ./src/Entity/ProductOptionValue.php

  namespace App\Entity;

  use Doctrine\ORM\Mapping as ORM;
  use Siganushka\ProductBundle\Entity\AbstractProductOptionValue;
  use Siganushka\ProductBundle\Repository\ProductOptionValueRepository;

  #[ORM\Entity(repositoryClass: ProductOptionValueRepository::class)]
  class ProductOptionValue extends AbstractProductOptionValue
  {
  }
  ```

  ```php
  // ./src/Entity/ProductVariant.php

  namespace App\Entity;

  use Doctrine\ORM\Mapping as ORM;
  use Siganushka\ProductBundle\Entity\AbstractProductVariant;
  use Siganushka\ProductBundle\Repository\ProductVariantRepository;

  #[ORM\Entity(repositoryClass: ProductVariantRepository::class)]
  class ProductVariant extends AbstractProductVariant
  {
  }
  ```

## 配置

- 4 个配置项全部改为必填，未配置会导致容器编译失败

  ```yaml
  # ./config/packages/siganushka_product.yaml

  siganushka_product:
      product_class: App\Entity\Product
      product_option_class: App\Entity\ProductOption
      product_option_value_class: App\Entity\ProductOptionValue
      product_variant_class: App\Entity\ProductVariant
  ```

## 变体

- 新增 `ProductVariantSynchronizer`，商品选项组合变化时自动同步变体集合（刷新时触发）
- 自动生成的变体默认为禁用状态，需要人工启用后方可售卖
- 移除变体相关控制器端点，写入变体请通过商品表单或自定义接口完成
- 变体价格可通过 `siganushka:product:price-update` 命令批量更新

## 路由

- 商品控制器不再携带 `#[Route]` 属性，改为显式导入路由文件，未导入时不会暴露任何端点：

  ```yaml
  # ./config/routes.yaml

  siganushka_product:
      resource: '@SiganushkaProductBundle/config/routes.php'
      prefix: /api
      stateless: true
  ```

## 表单与序列化

- `Form\ProductVariantCollectionType` 迁移为 `Form\Type\ProductVariantCollectionType`
- 移除 `Form\EventListener\ProductOptionValuesTextListener`，改用 `ProductOptionValuesTextType` 的视图转换逻辑
- 移除 `templates/form_theme.html.twig`，如曾引用 `@SiganushkaProduct/form_theme.html.twig` 请从 `twig.form_themes` 中删除
- 序列化分组配置位于 `config/serialization/*.yaml`，选项值的 `id` 不再输出
- 未安装 `symfony/ux-autocomplete` 时，`ProductVariantAutocompleteField` 的服务会被移除（表单类型不可用），请改用 `EntityType` 等替代方案

## 依赖

- `siganushka/generic-bundle` 升级到 `^1.3`
- `siganushka/media-bundle` 升级到 `^1.3`（媒体实体同样需要自行继承 `AbstractMedia`）
- `siganushka/doctrine-contracts` 升级到 `^1.3`
