# Product Bundle for symfony

[![Build Status](https://github.com/siganushka/product-bundle/actions/workflows/ci.yaml/badge.svg)](https://github.com/siganushka/product-bundle/actions/workflows/ci.yaml)
[![Latest Stable Version](https://poser.pugx.org/siganushka/product-bundle/v/stable)](https://packagist.org/packages/siganushka/product-bundle)
[![Latest Unstable Version](https://poser.pugx.org/siganushka/product-bundle/v/unstable)](https://packagist.org/packages/siganushka/product-bundle)
[![License](https://poser.pugx.org/siganushka/product-bundle/license)](https://packagist.org/packages/siganushka/product-bundle)

商品模块组件：商品、选项、选项值与 SKU 变体实体，变体自动同步，以及一组可选的 CRUD 接口。

### 安装

```bash
$ composer require siganushka/product-bundle
```

### 配置

```yaml
# ./config/packages/siganushka_product.yaml

siganushka_product:
    product_class: App\Entity\Product
    product_option_class: App\Entity\ProductOption
    product_option_value_class: App\Entity\ProductOptionValue
    product_variant_class: App\Entity\ProductVariant
```

四个配置项均为必填，且必须分别继承对应的抽象实体：

| 配置项                       | 抽象实体                             |
| ---------------------------- | ------------------------------------ |
| `product_class`              | `Entity\AbstractProduct`             |
| `product_option_class`       | `Entity\AbstractProductOption`       |
| `product_option_value_class` | `Entity\AbstractProductOptionValue`  |
| `product_variant_class`      | `Entity\AbstractProductVariant`      |

### 实体

组件只提供映射超类，需要在项目中继承（四者需同时继承，关联关系才能正常解析）：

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

`ProductOption`、`ProductOptionValue`、`ProductVariant` 同理，分别继承 `AbstractProductOption`、`AbstractProductOptionValue`、`AbstractProductVariant`。

> 商品的 `img` 关联指向媒体实体，需先安装并配置 `siganushka/media-bundle`（媒体实体继承 `AbstractMedia`）。

更新数据库结构：

```bash
$ php bin/console doctrine:schema:update --force
```

### 变体

- 商品选项组合变化后，`ProductVariantSynchronizer` 会在刷新时自动同步变体集合
- 自动生成的变体默认为禁用状态，需要人工启用后方可售卖
- 商品价格区间（`lowestPrice`、`highestPrice`）由变体价格自动维护，也可通过命令批量刷新：

```bash
$ php bin/console siganushka:product:price-update
```

### 路由

控制器不携带 `#[Route]` 属性，路由需显式导入，未导入时不会暴露任何端点：

```yaml
# ./config/routes.yaml

siganushka_product:
    resource: '@SiganushkaProductBundle/config/routes.php'
    prefix: /api
    stateless: true
```

| 方法            | 路径                     | 说明           |
| --------------- | ------------------------ | -------------- |
| `GET`           | `/products`              | 商品列表       |
| `POST`          | `/products`              | 创建商品       |
| `GET`           | `/products/{id}`         | 商品详情       |
| `PUT` / `PATCH` | `/products/{id}`         | 更新商品       |
| `DELETE`        | `/products/{id}`         | 删除商品       |
| `GET`           | `/product-options/{id}`  | 选项详情       |
| `PUT` / `PATCH` | `/product-options/{id}`  | 更新选项       |

### 表单

- `ProductType`：商品主表单，包含选项集合与变体集合
- `ProductOptionType`：选项，包含选项值集合
- `ProductOptionValueType`：选项值
- `ProductVariantType`：变体
- `ProductVariantAutocompleteField`：变体自动完成字段，需安装 `symfony/ux-autocomplete`，未安装时该服务不会被注册

### 序列化

序列化分组配置位于 `config/serialization/*.yaml`，控制器默认使用 `product.item`、`product.collection` 等分组，选项值的 `id` 不会输出。
