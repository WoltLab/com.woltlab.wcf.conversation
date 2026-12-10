<?php

/**
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

use wcf\system\database\table\column\IntDatabaseTableColumn;
use wcf\system\database\table\column\MediumintDatabaseTableColumn;
use wcf\system\database\table\column\NotNullInt10DatabaseTableColumn;
use wcf\system\database\table\index\DatabaseTableForeignKey;
use wcf\system\database\table\PartialDatabaseTable;

return [
    PartialDatabaseTable::create('wcf1_conversation')
        ->columns([
            IntDatabaseTableColumn::create('lastPostID'),
        ])
        ->foreignKeys([
            DatabaseTableForeignKey::create()
                ->columns(['lastPostID'])
                ->referencedTable('wcf1_conversation_message')
                ->referencedColumns(['messageID'])
                ->onDelete('SET NULL'),
        ]),
    PartialDatabaseTable::create('wcf1_conversation_to_user')
        ->columns([
            NotNullInt10DatabaseTableColumn::create('lastMessageTime')
                ->defaultValue(0),
        ]),
    PartialDatabaseTable::create('wcf1_conversation_message')
        ->columns([
            MediumintDatabaseTableColumn::create('reactions')
                ->notNull()
                ->defaultValue(0),
        ]),
];
