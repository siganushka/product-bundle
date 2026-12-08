<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Siganushka\Contracts\Doctrine\TimestampableInterface;
use Siganushka\Contracts\Doctrine\TimestampableTrait;
use Siganushka\ProductBundle\Repository\ProductOptionRepository;

/**
 * @template TProduct of AbstractProduct = AbstractProduct
 * @template TValue of AbstractProductOptionValue = AbstractProductOptionValue
 */
#[ORM\MappedSuperclass(repositoryClass: ProductOptionRepository::class)]
abstract class AbstractProductOption implements TimestampableInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    protected ?int $id = null;

    /**
     * @var TProduct|null
     */
    #[ORM\ManyToOne(inversedBy: 'options')]
    protected ?AbstractProduct $product = null;

    #[ORM\Column]
    protected ?string $name = null;

    /**
     * @var Collection<int, TValue>
     */
    #[ORM\OneToMany(targetEntity: AbstractProductOptionValue::class, mappedBy: 'option', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    protected Collection $values;

    public function __construct(?string $name = null)
    {
        $this->name = $name;
        $this->values = new ArrayCollection();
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return Collection<int, TValue>
     */
    public function getValues(): Collection
    {
        return $this->values;
    }

    /**
     * @param TValue $value
     */
    public function addValue(AbstractProductOptionValue $value): static
    {
        if (!$this->values->contains($value)) {
            $this->values[] = $value;
            $value->setOption($this);
        }

        return $this;
    }

    /**
     * @param TValue $value
     */
    public function removeValue(AbstractProductOptionValue $value): static
    {
        if ($this->values->removeElement($value)) {
            if ($value->getOption() === $this) {
                $value->setOption(null);
            }
        }

        return $this;
    }

    public function __clone(): void
    {
        $previousValues = $this->values->toArray();

        $this->id = null;
        $this->product = null;
        $this->values = new ArrayCollection();

        array_walk($previousValues, fn (AbstractProductOptionValue $value) => $this->addValue(clone $value));
    }
}
