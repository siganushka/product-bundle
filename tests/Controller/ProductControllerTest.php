<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;
use PHPUnit\Framework\TestCase;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\ProductBundle\Controller\ProductController;
use Siganushka\ProductBundle\Dto\ProductQueryDto;
use Siganushka\ProductBundle\Form\ProductType;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\SerializerInterface;

class ProductControllerTest extends TestCase
{
    public function testGetCollection(): void
    {
        $dto = new ProductQueryDto(name: 'Shirt');
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);
        $pagination = $this->createMock(PaginationInterface::class);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())
            ->method('createQueryBuilderWithQueryDto')
            ->with('p', $dto)
            ->willReturn($qb)
        ;
        $repository->expects(static::once())
            ->method('prepareQuery')
            ->with($query)
            ->willReturn($query)
        ;

        $qb->expects(static::once())->method('getQuery')->willReturn($query);

        $paginator = $this->createMock(PaginatorInterface::class);
        $paginator->expects(static::once())
            ->method('paginate')
            ->with($query, 2, 20)
            ->willReturn($pagination)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($pagination, 'json', static::callback(static fn (array $ctx): bool => ['product.collection'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"items":[]}')
        ;

        $controller = $this->createController($repository, serializer: $serializer);
        $response = $controller->getCollection($paginator, new PageQueryDto(2, 20), $dto);

        static::assertInstanceOf(JsonResponse::class, $response);
        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('{"items":[]}', $response->getContent());
    }

    public function testPostCollectionValidationFailed(): void
    {
        $product = new TestProduct();
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())->method('createNew')->willReturn($product);

        $form = $this->createMock(FormInterface::class);
        $form->expects(static::once())->method('submit')->with(['name' => '']);
        $form->expects(static::once())->method('isValid')->willReturn(false);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(static::once())
            ->method('create')
            ->with(ProductType::class, $product)
            ->willReturn($form)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($form, 'json', static::anything())
            ->willReturn('{"errors":["name"]}')
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::never())->method('persist');
        $em->expects(static::never())->method('flush');

        $request = new Request(content: '{"name":""}');
        $request->headers->set('Content-Type', 'application/json');

        $controller = $this->createController($repository, $formFactory, $serializer);
        $response = $controller->postCollection($request, $em);

        static::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        static::assertSame('{"errors":["name"]}', $response->getContent());
    }

    public function testPostCollectionSuccess(): void
    {
        $product = new TestProduct('T-Shirt');
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())->method('createNew')->willReturn($product);

        $form = $this->createMock(FormInterface::class);
        $form->expects(static::once())->method('submit')->with(['name' => 'T-Shirt']);
        $form->expects(static::once())->method('isValid')->willReturn(true);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(static::once())
            ->method('create')
            ->with(ProductType::class, $product)
            ->willReturn($form)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($product, 'json', static::callback(static fn (array $ctx): bool => ['product.item'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"name":"T-Shirt"}')
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::once())->method('persist')->with($product);
        $em->expects(static::once())->method('flush');

        $request = new Request(content: '{"name":"T-Shirt"}');
        $request->headers->set('Content-Type', 'application/json');

        $controller = $this->createController($repository, $formFactory, $serializer);
        $response = $controller->postCollection($request, $em);

        static::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        static::assertSame('{"name":"T-Shirt"}', $response->getContent());
    }

    public function testGetItem(): void
    {
        $product = new TestProduct('T-Shirt');

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($product, 'json', static::callback(static fn (array $ctx): bool => ['product.item'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"name":"T-Shirt"}')
        ;

        $controller = $this->createController($this->createMock(ProductRepository::class), serializer: $serializer);
        $response = $controller->getItem($product);

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('{"name":"T-Shirt"}', $response->getContent());
    }

    public function testPutItemWithPutAndPatch(): void
    {
        $product = new TestProduct('T-Shirt');

        $form = $this->createMock(FormInterface::class);
        $form->expects(static::exactly(2))
            ->method('submit')
            ->willReturnCallback(static function (array $data, bool $clearMissing) use ($form): FormInterface {
                static $calls = 0;
                ++$calls;
                static::assertSame(['name' => 'Updated'], $data);
                static::assertSame(1 === $calls, $clearMissing);

                return $form;
            })
        ;
        $form->expects(static::exactly(2))->method('isValid')->willReturn(true);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(static::exactly(2))
            ->method('create')
            ->with(ProductType::class, $product)
            ->willReturn($form)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::exactly(2))
            ->method('serialize')
            ->with($product, 'json', static::callback(static fn (array $ctx): bool => ['product.item'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"name":"Updated"}')
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::exactly(2))->method('flush');

        $controller = $this->createController($this->createMock(ProductRepository::class), $formFactory, $serializer);

        $putRequest = new Request(content: '{"name":"Updated"}');
        $putRequest->setMethod('PUT');
        $putRequest->headers->set('Content-Type', 'application/json');
        static::assertSame(Response::HTTP_OK, $controller->putItem($putRequest, $em, $product)->getStatusCode());

        $patchRequest = new Request(content: '{"name":"Updated"}');
        $patchRequest->setMethod('PATCH');
        $patchRequest->headers->set('Content-Type', 'application/json');
        static::assertSame(Response::HTTP_OK, $controller->putItem($patchRequest, $em, $product)->getStatusCode());
    }

    public function testDeleteItem(): void
    {
        $product = new TestProduct('T-Shirt');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::once())->method('remove')->with($product);
        $em->expects(static::once())->method('flush');

        $controller = $this->createController($this->createMock(ProductRepository::class));
        $response = $controller->deleteItem($em, $product);

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    }

    /**
     * @param ProductRepository<TestProduct> $repository
     */
    private function createController(
        ProductRepository $repository,
        ?FormFactoryInterface $formFactory = null,
        ?SerializerInterface $serializer = null,
    ): ProductController {
        $container = new Container();
        if (null !== $formFactory) {
            $container->set('form.factory', $formFactory);
        }
        if (null !== $serializer) {
            $container->set('serializer', $serializer);
        }

        $controller = new ProductController($repository);
        $controller->setContainer($container);

        return $controller;
    }
}
