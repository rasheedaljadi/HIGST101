<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Enums\AttributeTypeEnum;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shop\Http\Resources\AttributeOptionResource;
use Webkul\Shop\Http\Resources\AttributeResource;
use Webkul\Shop\Http\Resources\CategoryResource;
use Webkul\Shop\Http\Resources\CategoryTreeResource;

class CategoryController extends APIController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        protected CategoryRepository $categoryRepository,
        protected ProductRepository $productRepository
    ) {}

    /**
     * Get all categories.
     */
    public function index(): JsonResource
    {
        /**
         * These are the default parameters. By default, only the enabled category
         * will be shown in the current locale.
         */
        $defaultParams = [
            'status' => 1,
            'locale' => app()->getLocale(),
        ];

        $categories = $this->categoryRepository->getAll(array_merge($defaultParams, request()->all()));

        return CategoryResource::collection($categories);
    }

    /**
     * Get all categories in tree format.
     */
    public function tree(): JsonResource
    {
        $categories = $this->categoryRepository->getVisibleCategoryTree(core()->getCurrentChannel()->root_category_id);

        if (request()->boolean('only_with_products')) {
            $categoryIdsWithProducts = DB::table('product_categories')
                ->join('products', 'products.id', '=', 'product_categories.product_id')
                ->join('product_channels', 'product_channels.product_id', '=', 'products.id')
                ->join('product_flat', function ($join) {
                    $join->on('product_flat.product_id', '=', 'products.id')
                        ->where('product_flat.status', 1)
                        ->where('product_flat.visible_individually', 1)
                        ->where('product_flat.channel', core()->getCurrentChannelCode())
                        ->where('product_flat.locale', app()->getLocale());
                })
                ->where('product_channels.channel_id', core()->getCurrentChannel()->id)
                ->pluck('product_categories.category_id')
                ->unique()
                ->toArray();

            $categories = $this->filterCategoriesTree($categories, $categoryIdsWithProducts);
        }

        return CategoryTreeResource::collection($categories);
    }

    /**
     * Filter category tree recursively to keep only categories with products or with children that have products.
     */
    protected function filterCategoriesTree($categories, array $categoryIdsWithProducts)
    {
        return $categories->filter(function ($category) use ($categoryIdsWithProducts) {
            if ($category->children && $category->children->count()) {
                $filteredChildren = $this->filterCategoriesTree($category->children, $categoryIdsWithProducts);
                $category->setRelation('children', $filteredChildren);
            }

            $hasDirectProducts = in_array($category->id, $categoryIdsWithProducts);
            $hasValidChildren = $category->children && $category->children->count() > 0;

            return $hasDirectProducts || $hasValidChildren;
        })->values();
    }

    /**
     * Get filterable attributes for category.
     */
    public function getAttributes(): JsonResource
    {
        $categoryId = request('category_id');
        $searchQuery = request('query');

        if (! $categoryId && ! $searchQuery) {
            return AttributeResource::collection(collect());
        }

        $category = $this->categoryRepository->find($categoryId);
        if ($category && ! empty($category->filterableAttributes) && $category->filterableAttributes->count()) {
            $filterableAttributes = $category->filterableAttributes;
        } else {
            $filterableAttributes = $this->attributeRepository->getFilterableAttributes();
        }

        $productQuery = DB::table('products')
            ->select('products.id')
            ->distinct()
            ->leftJoin('product_channels', 'products.id', '=', 'product_channels.product_id')
            ->where('product_channels.channel_id', core()->getCurrentChannel()->id);

        if ($categoryId) {
            $subCatIds = DB::table('categories')->where('parent_id', $categoryId)->pluck('id')->toArray();
            $allCatIds = array_merge([$categoryId], $subCatIds);

            $productQuery->join('product_categories', 'product_categories.product_id', '=', 'products.id')
                ->whereIn('product_categories.category_id', $allCatIds);
        }

        if ($searchQuery) {
            $productQuery->join('product_attribute_values as name_pav', function ($join) {
                $join->on('products.id', '=', 'name_pav.product_id')
                    ->where('name_pav.attribute_id', function ($q) {
                        $q->select('id')->from('attributes')->where('code', 'name')->limit(1);
                    });
            })->where('name_pav.text_value', 'like', '%'.urldecode($searchQuery).'%');
        }

        $productIds = $productQuery->pluck('id')->toArray();

        $variantIds = DB::table('products')
            ->whereIn('parent_id', $productIds)
            ->pluck('id')
            ->toArray();

        $allProductIds = array_unique(array_merge($productIds, $variantIds));

        if (! empty($allProductIds)) {
            $usedAttributeIds = DB::table('product_attribute_values')
                ->whereIn('product_id', $allProductIds)
                ->where(function ($q) {
                    $q->whereNotNull('integer_value')->orWhereNotNull('text_value');
                })
                ->pluck('attribute_id')
                ->unique()
                ->toArray();

            $filterableAttributes = $filterableAttributes->filter(function ($attribute) use ($usedAttributeIds) {
                return in_array($attribute->id, $usedAttributeIds);
            })->values();
        } else {
            $filterableAttributes = collect();
        }

        return AttributeResource::collection($filterableAttributes);
    }

    /**
     * Get attribute options with pagination and search.
     */
    public function getAttributeOptions(int $attributeId): mixed
    {
        $attribute = $this->attributeRepository->findOrFail($attributeId);

        if ($attribute->type === AttributeTypeEnum::BOOLEAN->value) {
            return new JsonResponse([
                'data' => AttributeTypeEnum::getBooleanOptions(),
            ]);
        }

        $query = $attribute->options()
            ->with([
                'translation' => fn ($query) => $query->where('locale', core()->getCurrentLocale()->code),
            ]);

        $categoryId = request('category_id');
        $searchQuery = request('query');

        if ($categoryId || $searchQuery) {
            $productQuery = DB::table('products')
                ->select('products.id')
                ->distinct()
                ->leftJoin('product_channels', 'products.id', '=', 'product_channels.product_id')
                ->where('product_channels.channel_id', core()->getCurrentChannel()->id);

            if ($categoryId) {
                $productQuery->join('product_categories', 'product_categories.product_id', '=', 'products.id')
                    ->whereIn('product_categories.category_id', explode(',', $categoryId));
            }

            if ($searchQuery) {
                $productQuery->join('product_attribute_values as name_pav', function ($join) {
                    $join->on('products.id', '=', 'name_pav.product_id')
                        ->where('name_pav.attribute_id', function ($q) {
                            $q->select('id')->from('attributes')->where('code', 'name')->limit(1);
                        });
                })->where('name_pav.text_value', 'like', '%'.urldecode($searchQuery).'%');
            }

            $productIds = $productQuery->pluck('id')->toArray();

            $variantIds = DB::table('products')
                ->whereIn('parent_id', $productIds)
                ->pluck('id')
                ->toArray();

            $allProductIds = array_unique(array_merge($productIds, $variantIds));

            if (empty($allProductIds)) {
                return AttributeOptionResource::collection(collect());
            }

            if (in_array($attribute->type, [AttributeTypeEnum::SELECT->value])) {
                $usedOptionIds = DB::table('product_attribute_values')
                    ->where('attribute_id', $attributeId)
                    ->whereIn('product_id', $allProductIds)
                    ->whereNotNull('integer_value')
                    ->pluck('integer_value')
                    ->unique()
                    ->toArray();
            } else {
                $textValues = DB::table('product_attribute_values')
                    ->where('attribute_id', $attributeId)
                    ->whereIn('product_id', $allProductIds)
                    ->whereNotNull('text_value')
                    ->pluck('text_value')
                    ->toArray();

                $usedOptionIds = [];

                foreach ($textValues as $val) {
                    foreach (explode(',', $val) as $id) {
                        if (is_numeric(trim($id))) {
                            $usedOptionIds[] = (int) trim($id);
                        }
                    }
                }

                $usedOptionIds = array_unique($usedOptionIds);
            }

            $query->whereIn('attribute_options.id', $usedOptionIds);
        }

        if ($search = request('search')) {
            $query->where(function ($query) use ($search) {
                $query->whereHas('translation', fn ($query) => $query->where('label', 'like', "%{$search}%"))
                    ->orWhere('admin_name', 'like', "%{$search}%");
            });
        }

        $query->orderBy('sort_order');

        return AttributeOptionResource::collection($query->paginate());
    }

    /**
     * Get product maximum price.
     */
    public function getProductMaxPrice($categoryId = null): JsonResource
    {
        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $maxPrice = $this->productRepository
            ->setSearchEngine($searchEngine ?? 'database')
            ->getMaxPrice(['category_id' => $categoryId]);

        return new JsonResource([
            'max_price' => core()->convertPrice($maxPrice),
        ]);
    }
}
