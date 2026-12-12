<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Siganushka\ProductBundle\Controller\ProductOptionController;
use Siganushka\ProductBundle\Form\ProductOptionType;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOption;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\SerializerInterface;

class ProductOptionControllerTest extends TestCase
{
    public function testGetItem(): void
    {
        $option = new TestProductOption('Color');

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($option, 'json', static::callback(static fn (array $ctx): bool => ['product_option.item'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"name":"Color"}')
        ;

        $controller = $this->createController(serializer: $serializer);
        $response = $controller->getItem($option);

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('{"name":"Color"}', $response->getContent());
    }

    public function testPutItemValidationFailed(): void
    {
        $option = new TestProductOption('Color');

        $form = $this->createMock(FormInterface::class);
        $form->expects(static::once())->method('submit')->with(['name' => ''], true);
        $form->expects(static::once())->method('isValid')->willReturn(false);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(static::once())
            ->method('create')
            ->with(ProductOptionType::class, $option)
            ->willReturn($form)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($form, 'json', static::anything())
            ->willReturn('{"errors":["name"]}')
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::never())->method('flush');

        $request = new Request(content: '{"name":""}');
        $request->setMethod('PUT');
        $request->headers->set('Content-Type', 'application/json');

        $controller = $this->createController($formFactory, $serializer);
        $response = $controller->putItem($request, $em, $option);

        static::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        static::assertSame('{"errors":["name"]}', $response->getContent());
    }

    public function testPutItemPatchSuccess(): void
    {
        $option = new TestProductOption('Color');

        $form = $this->createMock(FormInterface::class);
        $form->expects(static::once())->method('submit')->with(['name' => 'Size'], false);
        $form->expects(static::once())->method('isValid')->willReturn(true);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(static::once())
            ->method('create')
            ->with(ProductOptionType::class, $option)
            ->willReturn($form)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($option, 'json', static::callback(static fn (array $ctx): bool => ['product_option.item'] === ($ctx['groups'] ?? null)))
            ->willReturn('{"name":"Size"}')
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::once())->method('flush');

        $request = new Request(content: '{"name":"Size"}');
        $request->setMethod('PATCH');
        $request->headers->set('Content-Type', 'application/json');

        $controller = $this->createController($formFactory, $serializer);
        $response = $controller->putItem($request, $em, $option);

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('{"name":"Size"}', $response->getContent());
    }

    private function createController(
        ?FormFactoryInterface $formFactory = null,
        ?SerializerInterface $serializer = null,
    ): ProductOptionController {
        $container = new Container();
        if (null !== $formFactory) {
            $container->set('form.factory', $formFactory);
        }
        if (null !== $serializer) {
            $container->set('serializer', $serializer);
        }

        $controller = new ProductOptionController();
        $controller->setContainer($container);

        return $controller;
    }
}
