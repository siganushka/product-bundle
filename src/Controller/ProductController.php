<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\ProductBundle\Dto\ProductQueryDto;
use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Form\ProductType;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

class ProductController extends AbstractController
{
    public function __construct(private readonly ProductRepository $repository)
    {
    }

    public function getCollection(PaginatorInterface $paginator, PageQueryDto $page, #[MapQueryString] ProductQueryDto $dto): Response
    {
        $qb = $this->repository->createQueryBuilderWithQueryDto('p', $dto);
        $query = $this->repository->prepareQuery($qb->getQuery());

        $pagination = $paginator->paginate($query, $page->page, $page->size);

        return $this->json($pagination, context: [
            'groups' => ['product.collection'],
        ]);
    }

    public function postCollection(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entity = $this->repository->createNew();

        $form = $this->createForm(ProductType::class, $entity);
        $form->submit($request->getPayload()->all());

        if (!$form->isValid()) {
            return $this->json($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $entityManager->persist($entity);
        $entityManager->flush();

        return $this->json($entity, Response::HTTP_CREATED, context: [
            'groups' => ['product.item'],
        ]);
    }

    public function getItem(AbstractProduct $entity): Response
    {
        return $this->json($entity, context: [
            'groups' => ['product.item'],
        ]);
    }

    public function putItem(Request $request, EntityManagerInterface $entityManager, AbstractProduct $entity): Response
    {
        $form = $this->createForm(ProductType::class, $entity);
        $form->submit($request->getPayload()->all(), !$request->isMethod('PATCH'));

        if (!$form->isValid()) {
            return $this->json($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $entityManager->flush();

        return $this->json($entity, context: [
            'groups' => ['product.item'],
        ]);
    }

    public function deleteItem(EntityManagerInterface $entityManager, AbstractProduct $entity): Response
    {
        $entityManager->remove($entity);
        $entityManager->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
