<?php

namespace App\Enums;

/**
 * The one icon and accent color of each part of Docket, used wherever that
 * part appears. Class names are written out so Tailwind can find them.
 *
 * @since 0.23.0
 */
enum Area: string
{
    case Dashboard = 'dashboard';
    case Inbox = 'inbox';
    case RecentlyOpened = 'recently-opened';
    case Favourites = 'favourites';
    case Archive = 'archive';
    case Search = 'search';
    case Lists = 'lists';
    case Tags = 'tags';
    case SavedViews = 'saved-views';
    case Reminders = 'reminders';
    case BrokenLinks = 'broken-links';
    case Media = 'media';
    case Trash = 'trash';
    case Storage = 'storage';
    case Capture = 'capture';
    case Email = 'email';
    case Feeds = 'feeds';
    case Settings = 'settings';
    case Profile = 'profile';
    case Features = 'features';
    case Rules = 'rules';
    case ImportExport = 'import';
    case Tools = 'tools';
    case Addons = 'addons';
    case Status = 'status';
    case Fetching = 'fetching';
    case Pdfs = 'pdfs';
    case PageCopies = 'page-copies';
    case Screenshots = 'screenshots';
    case Ai = 'ai';
    case Sync = 'sync';
    case Digest = 'digest';
    case Epub = 'epub';
    case Sharing = 'sharing';
    case Listen = 'listen';
    case Notes = 'notes';

    /**
     * The name of its file in resources/icons.
     *
     * @since 0.23.0
     */
    public function icon(): string
    {
        return match ($this) {
            self::Dashboard => 'squares-2x2',
            self::Inbox => 'book-open',
            self::RecentlyOpened => 'eye',
            self::Favourites => 'star',
            self::Archive => 'archive-box',
            self::Search => 'magnifying-glass',
            self::Lists => 'list-bullet',
            self::Tags => 'tag',
            self::SavedViews => 'bars-3-bottom-left',
            self::Reminders => 'bell',
            self::BrokenLinks => 'link-slash',
            self::Media => 'photo',
            self::Trash => 'trash',
            self::Storage => 'circle-stack',
            self::Capture => 'plus',
            self::Email => 'envelope',
            self::Feeds => 'rss',
            self::Settings => 'adjustments-horizontal',
            self::Profile => 'user-circle',
            self::Features => 'squares-2x2',
            self::Rules => 'funnel',
            self::ImportExport => 'arrow-down-tray',
            self::Tools => 'wrench',
            self::Addons => 'squares-2x2',
            self::Status => 'heart',
            self::Fetching => 'clock',
            self::Pdfs => 'document-text',
            self::PageCopies => 'document-duplicate',
            self::Screenshots => 'camera',
            self::Ai => 'sparkles',
            self::Sync => 'arrow-path',
            self::Digest => 'newspaper',
            self::Epub => 'bookmark-square',
            self::Sharing => 'share',
            self::Listen => 'speaker-wave',
            self::Notes => 'pencil-square',
        };
    }

    /**
     * A tinted chip for white backgrounds.
     *
     * @since 0.23.0
     */
    public function chip(): string
    {
        return match ($this) {
            self::Dashboard => 'bg-teal-50 text-teal-700',
            self::Inbox, self::Search => 'bg-sky-50 text-sky-700',
            self::Favourites, self::Digest => 'bg-amber-50 text-amber-700',
            self::Archive, self::Settings, self::Profile, self::Features, self::Tools, self::Addons, self::Fetching, self::Storage => 'bg-slate-100 text-slate-700',
            self::Lists, self::PageCopies, self::RecentlyOpened => 'bg-indigo-50 text-indigo-700',
            self::Tags, self::Epub => 'bg-emerald-50 text-emerald-700',
            self::SavedViews, self::Ai => 'bg-violet-50 text-violet-700',
            self::Reminders, self::Feeds => 'bg-orange-50 text-orange-700',
            self::BrokenLinks => 'bg-rose-50 text-rose-700',
            self::Media => 'bg-fuchsia-50 text-fuchsia-700',
            self::Trash, self::Pdfs => 'bg-red-50 text-red-700',
            self::Capture => 'bg-teal-50 text-teal-700',
            self::Email, self::Sharing => 'bg-blue-50 text-blue-700',
            self::Rules => 'bg-purple-50 text-purple-700',
            self::ImportExport, self::Sync => 'bg-cyan-50 text-cyan-700',
            self::Status => 'bg-lime-50 text-lime-800',
            self::Notes => 'bg-yellow-50 text-yellow-800',
            self::Screenshots, self::Listen => 'bg-pink-50 text-pink-700',
        };
    }

    /**
     * The icon color on the dark menu.
     *
     * @since 0.23.0
     */
    public function accent(): string
    {
        return match ($this) {
            self::Dashboard => 'text-teal-300',
            self::Inbox, self::Search => 'text-sky-300',
            self::Favourites, self::Digest => 'text-amber-300',
            self::Archive, self::Settings, self::Profile, self::Features, self::Tools, self::Addons, self::Fetching, self::Storage => 'text-slate-300',
            self::Lists, self::PageCopies, self::RecentlyOpened => 'text-indigo-300',
            self::Tags, self::Epub => 'text-emerald-300',
            self::SavedViews, self::Ai => 'text-violet-300',
            self::Reminders, self::Feeds => 'text-orange-300',
            self::BrokenLinks => 'text-rose-300',
            self::Media => 'text-fuchsia-300',
            self::Trash, self::Pdfs => 'text-red-300',
            self::Capture => 'text-teal-300',
            self::Email, self::Sharing => 'text-blue-300',
            self::Rules => 'text-purple-300',
            self::ImportExport, self::Sync => 'text-cyan-300',
            self::Status => 'text-lime-300',
            self::Notes => 'text-yellow-300',
            self::Screenshots, self::Listen => 'text-pink-300',
        };
    }
}
