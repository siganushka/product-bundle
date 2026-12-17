<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Siganushka\Contracts\Doctrine\EnableInterface;
use Siganushka\Contracts\Doctrine\EnableTrait;
use Siganushka\Contracts\Doctrine\TimestampableInterface;
use Siganushka\Contracts\Doctrine\TimestampableTrait;
use Siganushka\ProductBundle\Model\ProductVariantChoice;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;

/**
 * @template TProduct of AbstractProduct = AbstractProduct
 * @template TOptionValue of AbstractProductOptionValue = AbstractProductOptionValue
 */
#[ORM\MappedSuperclass(repositoryClass: ProductVariantRepository::class)]
#[ORM\UniqueConstraint(columns: ['product_id', 'code'])]
abstract class AbstractProductVariant implements EnableInterface, TimestampableInterface
{
    use EnableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    protected ?int $id = null;

    /**
     * @var TProduct|null
     */
    #[ORM\ManyToOne(inversedBy: 'variants')]
    protected ?AbstractProduct $product = null;

    #[ORM\Column]
    protected string $code;

    #[ORM\Column(nullable: true)]
    protected ?string $name = null;

    #[ORM\Column(nullable: true)]
    protected ?int $price = null;

    #[ORM\Column(nullable: true)]
    protected ?int $stock = null;

    /**
     * @var Collection<int, TOptionValue>
     */
    #[ORM\ManyToMany(targetEntity: AbstractProductOptionValue::class, inversedBy: 'variants')]
    #[ORM\JoinTable(name: 'product_variant_value')]
    #[ORM\JoinColumn(name: 'product_variant_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'product_option_value_id', onDelete: 'CASCADE')]
    #[ORM\OrderBy(['option' => 'ASC', 'id' => 'ASC'])]
    protected Collection $optionValues;

    /**
     * @param ProductVariantChoice<TOptionValue> $choice
     */
    public function __construct(ProductVariantChoice $choice = new ProductVariantChoice())
    {
        $this->code = $choice->code;
        $this->name = $choice->name;
        $this->optionValues = new ArrayCollection($choice->combinedOptionValues);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return TProduct|null
     */
    public function getProduct(): ?AbstractProduct
    {
        return $this->product;
    }

    /**
     * @param TProduct|null $product
     */
    public function setProduct(?AbstractProduct $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function refreshName(): static
    {
        $this->name = ProductVariantChoice::create(...$this->optionValues)->name;

        return $this;
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    public function setPrice(?int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getStock(): ?int
    {
        return $this->stock;
    }

    public function setStock(?int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    /**
     * @return Collection<int, TOptionValue>
     */
    public function getOptionValues(): Collection
    {
        return $this->optionValues;
    }
}
