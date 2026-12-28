<?php

namespace App\Mail;

use App\Support\Branding;
use App\Support\DisplayDate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The daily email, in HTML and plain text. Not queued: it counts as sent only
 * once it has gone.
 *
 * @since 0.23.0
 */
class DailyReading extends Mailable
{
    /**
     * @since 0.23.0
     *
     * @param  list<array{title: string, url: string, site: string, excerpt: string, meta: string}>  $reminders
     * @param  int  $more  due reminders not listed
     * @param  list<array{title: string, url: string, site: string, excerpt: string, meta: string}>  $picks
     * @param  list<array{title: string, url: string, site: string, excerpt: string, meta: string}>  $notices
     */
    public function __construct(
        public readonly array $reminders,
        public readonly int $more,
        public readonly array $picks,
        public readonly array $notices = [],
    ) {}

    /**
     * @since 0.23.0
     */
    public function envelope(): Envelope
    {
        $due = count($this->reminders) + $this->more;
        $reminders = $due === 0 ? '' : trans_choice(':count reminder|:count reminders', $due);
        $links = $this->picks === [] ? '' : trans_choice(':count link to read|:count links to read', count($this->picks));

        return new Envelope(subject: match (true) {
            $this->notices !== [] && $due === 0 && $this->picks === [] => __('AI assistant connection expiry'),
            $this->notices !== [] => __('Your :app daily email and connection expiry'),
            $due === 0 => __('Your :app reading for today'),
            $this->picks === [] => $reminders,
            default => __(':reminders and :links', ['reminders' => $reminders, 'links' => $links]),
        });
    }

    /**
     * @since 0.23.0
     */
    public function content(): Content
    {
        return new Content(view: 'emails.daily', text: 'emails.daily-text', with: [
            'brand' => Branding::name(),
            'color' => Branding::themeColor(),
            'icon' => url(Branding::icons()['touch']),
            'headline' => $this->envelope()->subject,
            'date' => DisplayDate::long(now()),
        ]);
    }
}
