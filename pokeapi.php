<?php
/**
 * Plugin Name: Simple Pokédex (Admin)
 * Description: Jednoduchý výpis Pokémonů s jejich schopnostmi, base_experience a zvukem.
 * Version: 1.1
 * Author: Žaneta Sabadková
 */

if (!defined('ABSPATH')) exit;

register_activation_hook(__FILE__, 'pokedex_install_table');

function pokedex_install_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'pokedex';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        base_experience INT,
        abilities TEXT,
        image_url VARCHAR(255),
        cry_url VARCHAR(255),
        date_added DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

add_action('admin_menu', 'pokedex_admin_menu');

function pokedex_admin_menu() {
    add_menu_page(
        'Pokédex Import',
        'Pokédex Import',
        'manage_options',
        'pokedex-import',
        'pokedex_admin_page',
        'dashicons-database-import',
        6
    );
}

function pokedex_admin_page() {
    echo '<div class="wrap">';
    echo '<h1>Import Pokémonů z PokeAPI</h1>';
    echo '<p>Stáhne všechny Pokémony a uloží je do databáze.</p>';
    echo '<form method="post"><input type="submit" name="pokedex_import" class="button button-primary" value="Načíst Pokémony z API"></form>';

    if (isset($_POST['pokedex_import'])) {
        pokedex_import_pokemon();
    }

    echo '</div>';
}


function pokedex_import_pokemon() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'pokedex';

    // Získáme seznam všech Pokémonů
    $url = 'https://pokeapi.co/api/v2/pokemon?limit=1000&offset=551';
    $response = wp_remote_get($url);

    if (is_wp_error($response)) {
        echo '<p>Nelze načíst seznam z API.</p>';
        return;
    }

    $data = json_decode(wp_remote_retrieve_body($response));
    if (!$data || empty($data->results)) {
        echo '<p>Žádná data k importu.</p>';
        return;
    }

    $count = 0;

    foreach ($data->results as $pokemon) {
        $details = wp_remote_get($pokemon->url);
        if (is_wp_error($details)) continue;

        $details_data = json_decode(wp_remote_retrieve_body($details));

        $name = sanitize_text_field($details_data->name);
        $base_exp = intval($details_data->base_experience ?? 0);
        $abilities = array_map(fn($a) => $a->ability->name, $details_data->abilities);
        $image = $details_data->sprites->front_default ?? '';

        $wpdb->insert(
            $table_name,
            [
                'name' => $name,
                'base_experience' => $base_exp,
                'abilities' => implode(', ', $abilities),
                'image_url' => $image,
            ]
        );

        $count++;

    }

    echo "<p>Importováno $count Pokémonů.</p>";
}

// === ADMIN MENU pro filtr ===
add_action('admin_menu', 'pokedex_filter_menu');

function pokedex_filter_menu() {
    add_submenu_page(
        'pokedex-import',           // nadřazená stránka
        'Pokédex Filtr',            // název stránky
        'Pokédex Filtr',            // text v menu
        'manage_options',           // oprávnění
        'pokedex-filter',           // slug
        'pokedex_filter_page'       // funkce
    );
}

function pokedex_filter_page() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'pokedex';

    // === Zpracování filtrů ===
    $ability_filter = isset($_GET['ability']) ? sanitize_text_field($_GET['ability']) : '';
    $exp_filter = isset($_GET['exp_range']) ? sanitize_text_field($_GET['exp_range']) : '';

    $where = "WHERE 1=1";

    // Filtr podle schopnosti
    if ($ability_filter) {
        $where .= $wpdb->prepare(" AND abilities LIKE %s", '%' . $wpdb->esc_like($ability_filter) . '%');
    }

    // Filtr podle rozsahu zkušeností
    if ($exp_filter) {
        switch ($exp_filter) {
            case '1-50': $where .= " AND base_experience BETWEEN 1 AND 50"; break;
            case '51-100': $where .= " AND base_experience BETWEEN 51 AND 100"; break;
            case '101-200': $where .= " AND base_experience BETWEEN 101 AND 200"; break;
            case '201+': $where .= " AND base_experience >= 201"; break;
        }
    }

    // === Načtení výsledků ===
    $pokemons = $wpdb->get_results("SELECT * FROM $table_name $where ORDER BY name ASC");

    echo '<div class="wrap">';
    echo '<h1>Pokédex – Filtrování Pokémonů</h1>';
    echo '<form method="get">';
    echo '<input type="hidden" name="page" value="pokedex-filter">';

    // Ability filter
    echo '<label><strong>Schopnost:</strong> </label>';
    echo '<input type="text" name="ability" value="' . esc_attr($ability_filter) . '" placeholder="např. chlorophyll"> ';

    // Base experience filter
    echo '<label style="margin-left:20px;"><strong>Base Experience:</strong> </label>';
    echo '<select name="exp_range">
            <option value="">-- Vše --</option>
            <option value="1-50" ' . selected($exp_filter, '1-50', false) . '>1–50</option>
            <option value="51-100" ' . selected($exp_filter, '51-100', false) . '>51–100</option>
            <option value="101-200" ' . selected($exp_filter, '101-200', false) . '>101–200</option>
            <option value="201+" ' . selected($exp_filter, '201+', false) . '>201+</option>
          </select> ';

    echo '<input type="submit" class="button button-primary" value="Filtrovat">';
    echo '</form>';

    echo '<hr><div class="pokedex-grid">';

    if ($pokemons) {
        foreach ($pokemons as $p) {
            echo '<div class="pokemon-card">';
            echo "<img src='{$p->image_url}' alt='{$p->name}' />";
            echo "<h3>" . ucfirst($p->name) . "</h3>";
            echo "<p><strong>Base Experience:</strong> {$p->base_experience}</p>";
            echo "<p><strong>Abilities:</strong> {$p->abilities}</p>";

            echo '</div>';
        }
    } else {
        echo '<p>Žádní Pokémoni neodpovídají filtru.</p>';
    }

    echo '</div></div>';

    // CSS styly
    echo '<style>
        .pokedex-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        .pokemon-card {
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
            background: #fff;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .pokemon-card img {
            width: 120px;
            height: 120px;
        }
    </style>';
}
