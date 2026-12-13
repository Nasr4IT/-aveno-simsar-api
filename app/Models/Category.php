<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory, HasLocalizedFields;

    protected $fillable = [
        'parent_id', 'name_ar', 'name_en', 'slug', 'kind', 'icon_path', 'sort_order', 'is_active',
    ];

    // What a section is for. Only 'sale' ads have a price or can be paid-featured;
    // a 'donation_request' ad may hide who posted it (Ad::hide_identity).
    public const KIND_SALE = 'sale';

    public const KIND_DONATION_REQUEST = 'donation_request';

    public const KIND_FREE_GIVEAWAY = 'free_giveaway';

    public const KINDS = [self::KIND_SALE, self::KIND_DONATION_REQUEST, self::KIND_FREE_GIVEAWAY];

    protected $attributes = ['kind' => self::KIND_SALE];

    protected static function booted(): void
    {
        // A subcategory always has its parent's kind (set at creation, and
        // kept in step when the parent's kind changes). Changing a kind also
        // re-labels the ads already in that section.
        static::saving(function (Category $category) {
            if ($category->parent_id && ($parent = self::find($category->parent_id))) {
                $category->kind = $parent->kind;
            }
        });

        static::saved(function (Category $category) {
            if (! $category->wasChanged('kind')) {
                return;
            }

            Ad::withTrashed()->where('category_id', $category->id)->update(['kind' => $category->kind]);
            $category->children()->get()->each(fn (Category $child) => $child->save());
        });
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            self::KIND_DONATION_REQUEST => __('طلبات تبرع'),
            self::KIND_FREE_GIVEAWAY => __('تبرعات مجانية'),
            default => __('بيع وشراء'),
        };
    }

    // The website's icon for this section's tile: known slugs first, then
    // the kind, so a donation section an admin adds still gets a fitting icon.
    public function iconName(): string
    {
        return match ($this->slug) {
            'cars' => 'car',
            'real-estate' => 'house',
            'motorcycles' => 'bike',
            'pets' => 'paw',
            'animals' => 'barn',
            default => match ($this->kind) {
                self::KIND_DONATION_REQUEST => 'handheart',
                self::KIND_FREE_GIVEAWAY => 'gift',
                default => 'box',
            },
        };
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function attributes_(): HasMany
    {
        // Named attributes_ to avoid clashing with Eloquent's own $attributes property.
        return $this->hasMany(CategoryAttribute::class);
    }

    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class);
    }
}
