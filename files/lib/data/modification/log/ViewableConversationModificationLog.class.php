<?php

namespace wcf\data\modification\log;

use wcf\data\DatabaseObjectDecorator;
use wcf\data\user\UserProfile;
use wcf\system\cache\runtime\UserProfileRuntimeCache;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\WCF;

/**
 * Provides a viewable conversation modification log.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @mixin ModificationLog
 * @extends DatabaseObjectDecorator<ModificationLog>
 */
class ViewableConversationModificationLog extends DatabaseObjectDecorator implements \Stringable
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = ModificationLog::class;

    /**
     * user profile object
     * @var ?UserProfile
     */
    protected $userProfile;

    /**
     * Returns readable representation of current log entry.
     *
     * @return  string
     */
    #[\Override]
    public function __toString()
    {
        return WCF::getLanguage()->getDynamicVariable(
            'wcf.conversation.log.conversation.' . $this->action,
            [
                'additionalData' => $this->additionalData,
                'author' => $this->username,
            ]
        );
    }

    /**
     * Returns the icon that represents the action of this log entry.
     *
     * @since 6.3
     */
    public function getIcon(): FontAwesomeIcon
    {
        return FontAwesomeIcon::fromValues(match ($this->action) {
            'addParticipants' => 'user-plus',
            'close' => 'lock',
            'leave' => 'right-from-bracket',
            'open' => 'lock-open',
            'removeParticipant' => 'user-minus',
            default => 'pencil',
        });
    }

    /**
     * Returns the profile object of the user who created the modification entry.
     *
     * @return UserProfile
     */
    public function getUserProfile()
    {
        if ($this->userProfile === null) {
            if ($this->userID !== null) {
                $this->userProfile = UserProfileRuntimeCache::getInstance()->getObject($this->userID);
            } else {
                $this->userProfile = UserProfile::getGuestUserProfile($this->username);
            }
        }

        return $this->userProfile;
    }
}
