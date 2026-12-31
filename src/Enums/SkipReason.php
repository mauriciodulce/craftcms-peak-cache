<?php

namespace MauricioDulce\PeakCache\Enums;

enum SkipReason: string
{
    case Disabled = 'disabled';
    case Method = 'method';
    case Header = 'header';
    case Cookie = 'cookie';
    case Panel = 'panel';
    case Address = 'address';
    case Pattern = 'pattern';
    case Query = 'query';
    case IgnoredParams = 'ignored-params';
    case DevServer = 'dev-server';
    case Status = 'status';
    case ContentType = 'content-type';
    case SetCookie = 'set-cookie';
    case Uncacheable = 'uncacheable';
    case Expired = 'expired';
    case ResponseHeader = 'response-header';
    case OtherSite = 'other-site';
    case Vetoed = 'vetoed';
    case Limit = 'limit';
    case Changed = 'changed';
    case Locked = 'locked';
    case Unstable = 'unstable';
    case Failed = 'failed';
    case Unreachable = 'unreachable';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'The cache is turned off.',
            self::Method => 'Only GET requests are saved.',
            self::Header => 'The request has a header that can change the response.',
            self::Cookie => 'The visitor has a session.',
            self::Panel => 'It is a control panel or action request.',
            self::Address => 'The address does not match the base URL of a site, or it cannot be a file name.',
            self::Pattern => 'The included and excluded pages leave it out.',
            self::Query => 'It has query parameters that are not cached.',
            self::IgnoredParams => 'It has ignored query parameters, and the page may print them.',
            self::DevServer => 'The Vite development server is running.',
            self::Status => 'The response is not a 200.',
            self::ContentType => 'The response is not UTF-8 HTML.',
            self::SetCookie => 'The response sets a cookie.',
            self::Uncacheable => 'The page asked not to be cached, or it has a session token or an image that is not ready.',
            self::Expired => 'The content had already expired when the page was ready.',
            self::ResponseHeader => 'The response has a header that a file would lose.',
            self::OtherSite => 'Craft answered with another site.',
            self::Vetoed => 'A plugin or the site’s own code asked not to save it.',
            self::Limit => 'The site reached its maximum number of pages.',
            self::Changed => 'The content changed while the page was rendering.',
            self::Locked => 'Another request was saving the same page.',
            self::Unstable => 'Its content changed every time that it was generated. A page that saves something while it renders cannot be cached.',
            self::Failed => 'The page could not be written. See the log.',
            self::Unreachable => 'The page did not respond, or it responded with an error.',
        };
    }
}
