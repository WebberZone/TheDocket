<?php

namespace App\Enums;

/**
 * The parts of Docket that can be turned off.
 *
 * @since 0.23.0
 */
enum Feature: string
{
    case Feeds = 'feeds';
    case EmailCapture = 'email';
    case Rules = 'rules';
    case SavedViews = 'saved-views';
    case Reminders = 'reminders';
    case LinkChecks = 'link-checks';
    case Pdfs = 'pdfs';
    case PageCopies = 'page-copies';
    case Screenshots = 'screenshots';
    case Ai = 'ai';
    case HighlightSync = 'highlight-sync';
    case Digest = 'digest';
    case Epub = 'epub';
    case Sharing = 'sharing';
    case Listen = 'listen';
    case Media = 'media';
    case Notes = 'notes';
    case AutoExports = 'auto-exports';

    /** @since 0.24.0 */
    case Assistants = 'assistants';

    /**
     * Where the switch sits in the cached settings map. Features that had a
     * setting of their own keep it.
     *
     * @since 0.23.0
     */
    public function key(): string
    {
        return match ($this) {
            self::LinkChecks => 'link_check.enabled',
            self::PageCopies => 'page_copy.enabled',
            self::Screenshots => 'screenshots.enabled',
            default => 'features.'.$this->value,
        };
    }

    /**
     * The settings row whose "enabled" entry is the switch, if one holds it.
     *
     * @since 0.23.0
     */
    public function row(): ?string
    {
        return match ($this) {
            self::Ai => 'ai',
            self::EmailCapture => 'email_capture',
            default => null,
        };
    }

    /**
     * The name shown on the Features tab.
     *
     * @since 0.23.0
     */
    public function label(): string
    {
        return match ($this) {
            self::Feeds => 'Feeds',
            self::EmailCapture => 'Email capture',
            self::Rules => 'Rules',
            self::SavedViews => 'Saved views',
            self::Reminders => 'Reminders',
            self::LinkChecks => 'Link checks',
            self::Pdfs => 'PDFs',
            self::PageCopies => 'Page copies',
            self::Screenshots => 'Screenshots',
            self::Ai => 'AI',
            self::HighlightSync => 'Send highlights to other apps',
            self::Digest => 'Daily digest',
            self::Epub => 'EPUB and Kindle',
            self::Sharing => 'Public sharing',
            self::Listen => 'Listen',
            self::Media => 'Media library',
            self::Notes => 'Notes',
            self::AutoExports => 'Automatic exports',
            self::Assistants => 'Claude and ChatGPT',
        };
    }

    /**
     * One line saying what it does.
     *
     * @since 0.23.0
     */
    public function description(): string
    {
        return match ($this) {
            self::Feeds => 'Save new entries from RSS and Atom feeds.',
            self::EmailCapture => __('Email links and newsletters to :app.'),
            self::Rules => 'Tag and list new links automatically.',
            self::SavedViews => 'Keep filters you use often.',
            self::Reminders => 'Come back to a link on a chosen day.',
            self::LinkChecks => 'Ask saved sites now and then whether the page is still there.',
            self::Pdfs => 'Upload, keep and read PDF files.',
            self::PageCopies => 'The whole original page, saved so it can still be opened if the site changes or goes. Uses more storage.',
            self::Screenshots => 'A small picture of the page, used as its thumbnail. Taken by Cloudflare.',
            self::Ai => 'Summaries and tag suggestions with your own key.',
            self::HighlightSync => 'Keep your highlights and notes in Readwise, Notion or Obsidian.',
            self::Digest => 'A few unread links to read next.',
            self::Epub => 'Download books or send them to a Kindle.',
            self::Sharing => 'Public list pages and feeds. Turning it back on reopens links you shared before.',
            self::Listen => 'Have articles read aloud by your browser.',
            self::Media => 'Browse the images saved with your articles.',
            self::Notes => 'Write your own note on any saved link, and search it.',
            self::AutoExports => 'A full library export every week, with the last four kept for you to download.',
            self::Assistants => 'Let Claude or ChatGPT search and read your library. What they read is sent to their makers.',
        };
    }

    /**
     * Where its icon and color come from.
     *
     * @since 0.23.0
     */
    public function area(): Area
    {
        return match ($this) {
            self::Feeds => Area::Feeds,
            self::EmailCapture => Area::Email,
            self::Rules => Area::Rules,
            self::SavedViews => Area::SavedViews,
            self::Reminders => Area::Reminders,
            self::LinkChecks => Area::BrokenLinks,
            self::Pdfs => Area::Pdfs,
            self::PageCopies => Area::PageCopies,
            self::Screenshots => Area::Screenshots,
            self::Ai, self::Assistants => Area::Ai,
            self::HighlightSync => Area::Sync,
            self::Digest => Area::Digest,
            self::Epub => Area::Epub,
            self::Sharing => Area::Sharing,
            self::Listen => Area::Listen,
            self::Media => Area::Media,
            self::Notes => Area::Notes,
            self::AutoExports => Area::ImportExport,
        };
    }
}
