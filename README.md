# Product Bundle

Product Bundle.

### Routing

The bundle ships an optional set of CRUD controllers for `Product` and
`ProductOption`. Their routes are **opt-in**: the controllers carry no `#[Route]`
attributes (their routes are defined in `config/routes.php`), so they are left out
of Symfony's `routing.controllers` auto-discovery and expose nothing until you
import them.

Import the bundle routes in your application:

```yaml
# config/routes.yaml
siganushka_product:
    resource: '@SiganushkaProductBundle/config/routes.php'
    prefix: /api
```
