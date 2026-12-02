<?php
declare(strict_types=1);
/*****************************************************************************
 * FanUpdate
 * Copyright (c) Jenny Ferenc
 * Copyright (c) 2020 by Ekaterina (contributor) http://scripts.robotess.net
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/gpl-3.0.html>.
 *
 * Note: post visibility is compared against UTC_TIMESTAMP() (not local server
 * time) so that scheduled/future posts are hidden correctly regardless of the
 * server's timezone setting.
 ******************************************************************************/
?>
<div id="fanupdate">
    <?php

    require_once('blog-config.php');
    require_once('functions.php');

    $fu = FanUpdate::instance();
    $fu->addOptFromDb();

    // ____________________________________________________________ ARCHIVES

    if (isset($_GET['view']) && $_GET['view'] === 'archive') {

        ?>
        <h2>Month Archives</h2>
        <ul class="fu-archive-list">
            <?php

            $query = "SELECT DATE_FORMAT( added, '%M %Y' ) AS get_month,
DATE_FORMAT( added, '%Y%m' ) AS get_monthx,
COUNT(entry_id) AS num_entry
FROM " . $fu->getOpt('blog_table') . '
WHERE is_public > 0 AND added <= UTC_TIMESTAMP()
GROUP BY get_monthx, get_month ORDER BY get_monthx DESC';

            $fu->db->Execute($query);

            while ($row = $fu->db->ReadRecord()) {
                echo '<li class="fu-archive-item"><a href="' . htmlspecialchars($fu->getCleanSelf(), ENT_QUOTES, 'UTF-8') . '?m=' . $row['get_monthx'] . '">' . $row['get_month'] . '</a> <span class="fu-archive-count">(' . $row['num_entry'] . ")</span></li>\n";
            }
            $fu->db->FreeResult();

            ?>
        </ul>

        <h2>Category Archives</h2>
        <ul class="fu-archive-list">
            <?php

            $query = 'SELECT j.cat_id, COUNT(b.entry_id) AS num_entry
FROM ' . $fu->getOpt('catjoin_table') . ' j
JOIN ' . $fu->getOpt('blog_table') . ' b ON j.entry_id=b.entry_id
WHERE b.is_public > 0 AND b.added <= UTC_TIMESTAMP()
GROUP BY j.cat_id';

            $rows  = $fu->db->GetAll($query);
            $names = fu_category_repository($fu)->namesByIds(
                array_map(static fn (array $row): int => (int) $row['cat_id'], $rows)
            );

            foreach (fu_sort_archive_categories($rows, $names) as $row) {
                echo '<li class="fu-archive-item"><a href="' . htmlspecialchars($fu->getCleanSelf(), ENT_QUOTES, 'UTF-8') . '?c=' . $row['cat_id'] . '">' . htmlspecialchars($row['cat_name'], ENT_QUOTES, 'UTF-8') . '</a> <span class="fu-archive-count">(' . $row['num_entry'] . ")</span></li>\n";
            }

            ?>
        </ul>
        <?php

    } else {

// ____________________________________________________________ DISPLAY ENTRIES QUERY

        $single_page = false;
        $params = [];

        $query = 'SELECT b.* FROM ' . $fu->getOpt('blog_table') . ' b';

        if (isset($_GET['c'])) {
            $c = (int)$_GET['c'];
            $query .= ' JOIN ' . $fu->getOpt('catjoin_table') . ' j ON b.entry_id=j.entry_id';
        }

        $query .= ' WHERE b.is_public > 0 AND b.added <= UTC_TIMESTAMP()';

        if (isset($_GET['c'])) {

            $query .= ' AND j.cat_id = ?';
            $params[] = $c;

        } elseif (!empty($_GET['q'])) {

            $q = fu_fulltext_search_term($_GET['q']);

            if ($q === '') {
                $query .= ' AND 1 = 0';
            } else {
                $query .= ' AND MATCH (b.title, b.body) AGAINST (? IN BOOLEAN MODE)';
                $params[] = $q;
            }

        } elseif (!empty($_GET['id'])) {

            $id = (int)$_GET['id'];
            $query .= ' AND b.entry_id = ?';
            $params[] = $id;

            $single_page = true;

        } elseif (!empty($_GET['m'])) {

            $m = (int)$_GET['m'];
            $query .= " AND DATE_FORMAT(b.added, '%Y%m') = ?";
            $params[] = (string) $m;
        }

        $query .= ' ORDER BY b.added DESC';

        if (!empty($q)) {
            echo '<p>Search results for <strong>' . htmlspecialchars($q, ENT_QUOTES, 'UTF-8') . "</strong></p>\n";
        }

        // $main_limit is declared by the host page (e.g. $main_limit = 5).
        // Cast to int to satisfy strict_types; default to 5 if unset.
        $fu->printBlog($query, (int)($main_limit ?? 5), $single_page, $params);
    }

    $fu->printBlogFooter();

    ?>
</div><!-- END #fanupdate -->
