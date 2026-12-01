<?php

namespace App\Models;

use App\Support\MessageRenderer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'body',
    ];

    /**
     * Render template dengan variabel, contoh: {{nama}}, {{nomor}}.
     *
     * @param  array<string, scalar|\Stringable|null>  $variables
     */
    public function render(array $variables = []): string
    {
        return MessageRenderer::render($this->body, $variables);
    }
}
