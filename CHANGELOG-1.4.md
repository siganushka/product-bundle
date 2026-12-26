# 更新日志

## 1.4.0 (未发布)

### 新增

- `ProductRepository::prepareQuery()`，为商品列表声明 `img`、`options`、`variants` 的默认 eager 加载策略，避免分页后逐条查询主图、选项与变体

### 变更

- 商品列表接口改为向分页器传递 `Query`（而非 `QueryBuilder`），使 `prepareQuery()` 设置的加载策略生效

### 弃用

- `ProductRepository::createQueryBuilderFromDto()`，改用 `createQueryBuilderWithQueryDto()`，将在 2.0 移除
