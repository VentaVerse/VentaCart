<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = ['store_id', 'slug', 'name', 'subject', 'body', 'type', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** The subject is plain text: what a value carries for the body, tags and entities, is taken out. */
    public function renderSubject(array $data): string
    {
        return $this->replacePlaceholders($this->subject, array_map(
            fn ($value) => html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $data,
        ));
    }

    public function renderBody(array $data): string
    {
        return $this->replacePlaceholders($this->body, $data);
    }

    /** One pass, so a value holding braces is printed as it is and never filled in itself. */
    private function replacePlaceholders(string $text, array $data): string
    {
        $pairs = [];
        foreach ($data as $key => $value) {
            $pairs['{' . $key . '}'] = (string) $value;
        }

        return $pairs === [] ? $text : strtr($text, $pairs);
    }
}
