<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A dashboard banner made by Nexora on the monitor site. See DashboardBanners.
 */
class DashboardBanner extends Model
{
    protected $fillable = [
        'title', 'message', 'language', 'theme', 'starts_on', 'ends_on',
        'roles', 'sites', 'link_url', 'link_text', 'is_active',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'roles' => 'array',
        'sites' => 'array',
        'is_active' => 'boolean',
    ];

    /** The data an institute gets (no ids of people, nothing private) */
    public function toFeed(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'language' => $this->language,
            'theme' => $this->theme,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'roles' => array_values($this->roles ?? []),
            'link_url' => $this->link_url,
            'link_text' => $this->link_text,
            'version' => optional($this->updated_at)->timestamp,
        ];
    }
}
