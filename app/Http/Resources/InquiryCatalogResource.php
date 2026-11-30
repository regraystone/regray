<?php

namespace App\Http\Resources;

use App\Enums\PropertyType;
use App\Models\Brand;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\ServiceType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything the Inquire page offers but its stones, which come a page at a time
 * (ListInquiryStonesAction), as the page's props. Shared by the page
 * that starts an inquiry and the one that edits it, so both offer the same
 * catalogue. `propertyTypes` are Residential and Commercial with their
 * picture cards (PropertyType::thumbnailPath()).
 *
 * @property array{serviceTypes: Collection<int, ServiceType>, brands: Collection<int, Brand>, edgeProfiles: Collection<int, EdgeProfile>, finishes: Collection<int, Finish>} $resource
 */
class InquiryCatalogResource extends JsonResource
{
    /**
     * @return array{serviceTypes: array<int, mixed>, propertyTypes: list<array{value: string, label: string, image: string}>, brands: array<int, mixed>, edgeProfiles: array<int, mixed>, finishes: array<int, mixed>}
     */
    public function toArray(Request $request): array
    {
        return [
            'serviceTypes' => InquiryServiceTypeResource::collection($this->resource['serviceTypes'])->resolve($request),
            'propertyTypes' => array_map(fn (PropertyType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'image' => ShowcaseCardResource::resolveThumbnailUrl($type->thumbnailPath()),
            ], PropertyType::cases()),
            'brands' => InquiryBrandResource::collection($this->resource['brands'])->resolve($request),
            'edgeProfiles' => InquiryFinishingResource::collection($this->resource['edgeProfiles'])->resolve($request),
            'finishes' => InquiryFinishingResource::collection($this->resource['finishes'])->resolve($request),
        ];
    }
}
