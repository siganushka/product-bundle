# 更新日志

## 1.3.0 (2026-12-22)

### 新增

- `Synchronizer\ProductVariantSynchronizer`，按选项组合自动同步商品变体
- `Command\ProductPriceUpdateCommand`，批量更新商品价格（游标分批）
- `Doctrine\ProductPriceUpdateListener` 与 `Doctrine\ProductVariantUpdateListener`
- `Model\ProductVariantChoiceGenerator`
- `Form\Type\ProductOptionCollectionType` 与 `Form\Type\ProductVariantCollectionType`
- `Entity\AbstractProductOptionValue`，选项值改为独立抽象实体
- `config/serialization` 序列化分组配置
- 中英文校验器翻译文件
- 列表接口支持显式分页参数（`page`、`size`）

### 变更

- `Product`、`ProductOption`、`ProductOptionValue`、`ProductVariant` 全部改为映射超类（`Abstract*`），由项目自行继承实现
- 4 个 `*_class` 配置项改为必填，不再提供默认实体
- `Form\ProductVariantCollectionType` 迁移为 `Form\Type\ProductVariantCollectionType`
- 商品变体名称与选项值保持同步，价格计算逻辑重构
- 自动生成的变体默认处于禁用状态
- 默认选项值 `code` 缩短为 7 位
- 移除变体相关控制器端点，商品路由改为显式导入（不再参与 `routing.controllers` 自动发现）
- 去除冗余的长度与唯一性校验约束
- 序列化时排除选项值的 `id`
- 依赖 `siganushka/generic-bundle: ^1.3`、`siganushka/media-bundle: ^1.3` 与 `siganushka/doctrine-contracts: ^1.3`

### 移除

- `Entity\Product`、`Entity\ProductOption`、`Entity\ProductOptionValue`、`Entity\ProductVariant`
- `Doctrine\ProductListener`
- `Form\EventListener\ProductOptionValuesTextListener`
- `Form\ProductVariantCollectionType`
- `templates/form_theme.html.twig` 及 `twigcs` 配置

### 修复

- 商品数量上限低于下限时未拦截的问题
- 字符串转换器丢失 `"0"` 选项值的问题
- 未安装 `symfony/ux-autocomplete` 时，自动完成字段的服务未注册，避免容器编译失败
- 变体克隆与价格更新命令的健壮性问题
- 路由属性加载器在不同 `Symfony` 版本间的兼容问题
- 混合配置（`true` 与数组并存）的解析
