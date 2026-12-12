<?php

namespace Database\Seeders;

use App\Models\Website\CmsContentType;
use Illuminate\Database\Seeder;

class HomepageCmsContentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'services' => ['Services', 'Service pages and offers shown on the homepage.', 1],
            'taxi' => ['Destinations', 'Destination content shown on the homepage.', 2],
            'things-to-do' => ['Things to Do', 'Activities and experiences shown on the homepage.', 3],
            'blogs' => ['Travel Stories', 'Travel articles and guides shown on the homepage.', 4],
            'partners' => ['Partners', 'Partner profiles and logos shown on the homepage.', 5],
            'testimonials' => ['Testimonials', 'Client reviews with the reviewer name, review text, portrait, and rating.', 6],
        ];

        foreach ($types as $slug => [$title, $description, $order]) {
            $type = CmsContentType::withTrashed()->firstOrNew(['slug' => $slug]);
            if ($type->trashed()) {
                $type->restore();
            }

            $type->title = $type->title ?: $title;
            $type->description = $type->description ?: $description;
            $type->display_order ??= $order;
            $type->is_active ??= true;
            $type->save();

            if ($type->slug !== $slug || blank($type->title)) {
                throw new \RuntimeException("Homepage CMS content type [{$slug}] was not made available.");
            }
        }
    }
}
