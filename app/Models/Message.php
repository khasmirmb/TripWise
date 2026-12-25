<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Message extends Model
{
    use HasFactory;

    protected $fillable = ['email', 'subject', 'message', 'read'];

    protected $casts = ['read' => 'boolean'];

    /** Opens the reader's mail program with the message quoted. mailto addresses are encoded: a stranger typed this one. */
    public function replyLink(): string
    {
        $quote = "\n\n\nOn {$this->created_at?->format('M j, Y')} you wrote:\n> " . str_replace("\n", "\n> ", Str::limit($this->message, 500));

        return 'mailto:' . str_replace('%40', '@', rawurlencode($this->email))
            . '?subject=' . rawurlencode(Str::startsWith(mb_strtolower($this->subject), 're:') ? $this->subject : 'Re: ' . $this->subject)
            . '&body=' . rawurlencode(str_replace("\n", "\r\n", str_replace("\r", '', $quote)));
    }
}
