<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Siganushka\Contracts\Doctrine\TimestampableInterface;
use Siganushka\Contracts\Doctrine\TimestampableTrait;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\ProductBundle\Repository\ProductOptionValueRepository;

/**
 * @template TOption of AbstractProductOption = AbstractProductOption
 * @template TVariant of AbstractProductVariant = AbstractProductVariant
 * @template TMedia of MediaInterface = MediaInterface
 */
#[ORM\MappedSuperclass(repositoryClass: ProductOptionValueRepository::class)]
#[ORM\UniqueConstraint(columns: ['option_id', 'code'])]
abstract class AbstractProductOptionValue implements TimestampableInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    protected ?int $id = null;

    /**
     * @var TOption|null
     */
    #[ORM\ManyToOne(inversedBy: 'values')]
    protected ?AbstractProductOption $option = null;

    #[ORM\Column]
    protected string $code;

    #[ORM\Column]
    protected ?string $name = null;

    /**
     * @var TMedia|null
     */
    #[ORM\ManyToOne]
    protected ?MediaInterface $img = null;

    /**
     * @var Collection<int, TVariant>
     */
    #[ORM\ManyToMany(targetEntity: AbstractProductVariant::class, mappedBy: 'optionValues', cascade: ['all'])]
    protected Collection $variants;

    /**
     * @param TMedia|null $img
     */
    public function __construct(?string $code = null, ?string $name = null, ?MediaInterface $img = null)
    {
        $code ??= str_pad(base_convert((string) random_int(0, 36 ** 7 - 1), 10, 36), 7, '0', \STR_PAD_LEFT);
        if ('' === $code || str_contains($code, '-')) {
            throw new \InvalidArgumentException(\sprintf('The option value code "%s" cannot be empty or contain "-".', $code));
        }

        $this->code = $code;
        $this->name = $name;
        $this->img = $img;
        $this->variants = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return TOption|null
     */
    public function getOption(): ?AbstractProductOption
    {
        return $this->option;
    }

    /**
     * @param TOption|null $option
     */
    public function setOption(?AbstractProductOption $option): static
    {
        $this->option = $option;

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
        foreach ($this->variants as $variant) {
            $variant->refreshName();
        }

        return $this;
    }

    /**
     * @return TMedia|null
     */
    public function getImg(): ?MediaInterface
    {
        return $this->img;
    }

    /**
     * @param TMedia|null $img
     */
    public function setImg(?MediaInterface $img): static
    {
        $this->img = $img;

        return $this;
    }

    /**
     * @return Collection<int, TVariant>
     */
    public function getVariants(): Collection
    {
        return $this->variants;
    }

    public function getVariantsCount(): int
    {
        return $this->variants->filter(static fn (AbstractProductVariant $item) => $item->isEnabled())->count();
    }

    public function __clone(): void
    {
        $this->id = null;
        $this->variants = new ArrayCollection();
    }
}
