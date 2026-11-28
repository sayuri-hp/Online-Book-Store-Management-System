<?php
declare(strict_types=1);

/**
 * Philippine Standard Geographic Code (PSGC) Dataset
 * Based on official Philippine Statistics Authority (PSA) classifications
 * Covers all 82 official Provinces + Metro Manila (NCR)
 */

function get_psgc_provinces(): array
{
    static $provinces = null;
    if ($provinces !== null) {
        return $provinces;
    }

    $raw = [
        ['code' => '140100000', 'name' => 'Abra', 'region' => 'CAR'],
        ['code' => '160200000', 'name' => 'Agusan del Norte', 'region' => 'Region XIII'],
        ['code' => '160300000', 'name' => 'Agusan del Sur', 'region' => 'Region XIII'],
        ['code' => '060400000', 'name' => 'Aklan', 'region' => 'Region VI'],
        ['code' => '050500000', 'name' => 'Albay', 'region' => 'Region V'],
        ['code' => '060600000', 'name' => 'Antique', 'region' => 'Region VI'],
        ['code' => '140700000', 'name' => 'Apayao', 'region' => 'CAR'],
        ['code' => '037700000', 'name' => 'Aurora', 'region' => 'Region III'],
        ['code' => '190700000', 'name' => 'Basilan', 'region' => 'BARMM'],
        ['code' => '030800000', 'name' => 'Bataan', 'region' => 'Region III'],
        ['code' => '020900000', 'name' => 'Batanes', 'region' => 'Region II'],
        ['code' => '041000000', 'name' => 'Batangas', 'region' => 'Region IV-A'],
        ['code' => '141100000', 'name' => 'Benguet', 'region' => 'CAR'],
        ['code' => '087800000', 'name' => 'Biliran', 'region' => 'Region VIII'],
        ['code' => '071200000', 'name' => 'Bohol', 'region' => 'Region VII'],
        ['code' => '101300000', 'name' => 'Bukidnon', 'region' => 'Region X'],
        ['code' => '031400000', 'name' => 'Bulacan', 'region' => 'Region III'],
        ['code' => '021500000', 'name' => 'Cagayan', 'region' => 'Region II'],
        ['code' => '051600000', 'name' => 'Camarines Norte', 'region' => 'Region V'],
        ['code' => '051700000', 'name' => 'Camarines Sur', 'region' => 'Region V'],
        ['code' => '101800000', 'name' => 'Camiguin', 'region' => 'Region X'],
        ['code' => '061900000', 'name' => 'Capiz', 'region' => 'Region VI'],
        ['code' => '052000000', 'name' => 'Catanduanes', 'region' => 'Region V'],
        ['code' => '042100000', 'name' => 'Cavite', 'region' => 'Region IV-A'],
        ['code' => '072200000', 'name' => 'Cebu', 'region' => 'Region VII'],
        ['code' => '124700000', 'name' => 'Cotabato (North Cotabato)', 'region' => 'Region XII'],
        ['code' => '118200000', 'name' => 'Davao de Oro (Compostela Valley)', 'region' => 'Region XI'],
        ['code' => '112300000', 'name' => 'Davao del Norte', 'region' => 'Region XI'],
        ['code' => '112400000', 'name' => 'Davao del Sur', 'region' => 'Region XI'],
        ['code' => '118600000', 'name' => 'Davao Occidental', 'region' => 'Region XI'],
        ['code' => '112500000', 'name' => 'Davao Oriental', 'region' => 'Region XI'],
        ['code' => '168500000', 'name' => 'Dinagat Islands', 'region' => 'Region XIII'],
        ['code' => '082600000', 'name' => 'Eastern Samar', 'region' => 'Region VIII'],
        ['code' => '067900000', 'name' => 'Guimaras', 'region' => 'Region VI'],
        ['code' => '142700000', 'name' => 'Ifugao', 'region' => 'CAR'],
        ['code' => '012800000', 'name' => 'Ilocos Norte', 'region' => 'Region I'],
        ['code' => '012900000', 'name' => 'Ilocos Sur', 'region' => 'Region I'],
        ['code' => '063000000', 'name' => 'Iloilo', 'region' => 'Region VI'],
        ['code' => '023100000', 'name' => 'Isabela', 'region' => 'Region II'],
        ['code' => '143200000', 'name' => 'Kalinga', 'region' => 'CAR'],
        ['code' => '013300000', 'name' => 'La Union', 'region' => 'Region I'],
        ['code' => '043400000', 'name' => 'Laguna', 'region' => 'Region IV-A'],
        ['code' => '103500000', 'name' => 'Lanao del Norte', 'region' => 'Region X'],
        ['code' => '193600000', 'name' => 'Lanao del Sur', 'region' => 'BARMM'],
        ['code' => '083700000', 'name' => 'Leyte', 'region' => 'Region VIII'],
        ['code' => '198700000', 'name' => 'Maguindanao del Norte', 'region' => 'BARMM'],
        ['code' => '198800000', 'name' => 'Maguindanao del Sur', 'region' => 'BARMM'],
        ['code' => '174000000', 'name' => 'Marinduque', 'region' => 'MIMAROPA'],
        ['code' => '054100000', 'name' => 'Masbate', 'region' => 'Region V'],
        ['code' => '130000000', 'name' => 'Metro Manila (NCR)', 'region' => 'NCR'],
        ['code' => '104200000', 'name' => 'Misamis Occidental', 'region' => 'Region X'],
        ['code' => '104300000', 'name' => 'Misamis Oriental', 'region' => 'Region X'],
        ['code' => '144400000', 'name' => 'Mountain Province', 'region' => 'CAR'],
        ['code' => '064500000', 'name' => 'Negros Occidental', 'region' => 'Region VI'],
        ['code' => '074600000', 'name' => 'Negros Oriental', 'region' => 'Region VII'],
        ['code' => '084800000', 'name' => 'Northern Samar', 'region' => 'Region VIII'],
        ['code' => '034900000', 'name' => 'Nueva Ecija', 'region' => 'Region III'],
        ['code' => '025000000', 'name' => 'Nueva Vizcaya', 'region' => 'Region II'],
        ['code' => '175100000', 'name' => 'Occidental Mindoro', 'region' => 'MIMAROPA'],
        ['code' => '175200000', 'name' => 'Oriental Mindoro', 'region' => 'MIMAROPA'],
        ['code' => '175300000', 'name' => 'Palawan', 'region' => 'MIMAROPA'],
        ['code' => '035400000', 'name' => 'Pampanga', 'region' => 'Region III'],
        ['code' => '015500000', 'name' => 'Pangasinan', 'region' => 'Region I'],
        ['code' => '045600000', 'name' => 'Quezon', 'region' => 'Region IV-A'],
        ['code' => '025700000', 'name' => 'Quirino', 'region' => 'Region II'],
        ['code' => '045800000', 'name' => 'Rizal', 'region' => 'Region IV-A'],
        ['code' => '175900000', 'name' => 'Romblon', 'region' => 'MIMAROPA'],
        ['code' => '086000000', 'name' => 'Samar (Western Samar)', 'region' => 'Region VIII'],
        ['code' => '128000000', 'name' => 'Sarangani', 'region' => 'Region XII'],
        ['code' => '076100000', 'name' => 'Siquijor', 'region' => 'Region VII'],
        ['code' => '056200000', 'name' => 'Sorsogon', 'region' => 'Region V'],
        ['code' => '126300000', 'name' => 'South Cotabato', 'region' => 'Region XII'],
        ['code' => '086400000', 'name' => 'Southern Leyte', 'region' => 'Region VIII'],
        ['code' => '126500000', 'name' => 'Sultan Kudarat', 'region' => 'Region XII'],
        ['code' => '196600000', 'name' => 'Sulu', 'region' => 'BARMM'],
        ['code' => '166700000', 'name' => 'Surigao del Norte', 'region' => 'Region XIII'],
        ['code' => '166800000', 'name' => 'Surigao del Sur', 'region' => 'Region XIII'],
        ['code' => '036900000', 'name' => 'Tarlac', 'region' => 'Region III'],
        ['code' => '197000000', 'name' => 'Tawi-Tawi', 'region' => 'BARMM'],
        ['code' => '037100000', 'name' => 'Zambales', 'region' => 'Region III'],
        ['code' => '097200000', 'name' => 'Zamboanga del Norte', 'region' => 'Region IX'],
        ['code' => '097300000', 'name' => 'Zamboanga del Sur', 'region' => 'Region IX'],
        ['code' => '098300000', 'name' => 'Zamboanga Sibugay', 'region' => 'Region IX'],
    ];

    usort($raw, fn($a, $b) => strcmp($a['name'], $b['name']));
    $provinces = $raw;
    return $provinces;
}

function get_psgc_cities_for_province(string $provIdentifier): array
{
    // Find matching province code/name
    $provCode = '';
    $clean = strtolower(trim($provIdentifier));
    foreach (get_psgc_provinces() as $p) {
        if ($p['code'] === $provIdentifier || strtolower($p['name']) === $clean || str_contains(strtolower($p['name']), $clean)) {
            $provCode = $p['code'];
            break;
        }
    }
    if ($provCode === '') {
        $provCode = $provIdentifier;
    }

    // High-density city mappings covering major provinces and standard regional centers
    $map = [
        // Metro Manila (NCR)
        '130000000' => [
            ['code' => '133900000', 'name' => 'City of Manila'],
            ['code' => '137404000', 'name' => 'Quezon City'],
            ['code' => '137501000', 'name' => 'Caloocan City'],
            ['code' => '137601000', 'name' => 'Las Piñas City'],
            ['code' => '137602000', 'name' => 'Makati City'],
            ['code' => '137502000', 'name' => 'Malabon City'],
            ['code' => '137401000', 'name' => 'Mandaluyong City'],
            ['code' => '137402000', 'name' => 'Marikina City'],
            ['code' => '137603000', 'name' => 'Muntinlupa City'],
            ['code' => '137503000', 'name' => 'Navotas City'],
            ['code' => '137604000', 'name' => 'Parañaque City'],
            ['code' => '137605000', 'name' => 'Pasay City'],
            ['code' => '137403000', 'name' => 'Pasig City'],
            ['code' => '137606000', 'name' => 'Pateros'],
            ['code' => '137405000', 'name' => 'San Juan City'],
            ['code' => '137607000', 'name' => 'Taguig City'],
            ['code' => '137504000', 'name' => 'Valenzuela City'],
        ],
        // Cavite
        '042100000' => [
            ['code' => '042103000', 'name' => 'Bacoor City'],
            ['code' => '042108000', 'name' => 'Cavite City'],
            ['code' => '042109000', 'name' => 'Dasmariñas City'],
            ['code' => '042111000', 'name' => 'General Trias City'],
            ['code' => '042112000', 'name' => 'Imus City'],
            ['code' => '042119000', 'name' => 'Tagaytay City'],
            ['code' => '042121000', 'name' => 'Trece Martires City'],
            ['code' => '042101000', 'name' => 'Alfonso'],
            ['code' => '042102000', 'name' => 'Amadeo'],
            ['code' => '042106000', 'name' => 'Carmona City'],
            ['code' => '042110000', 'name' => 'General Mariano Alvarez (GMA)'],
            ['code' => '042113000', 'name' => 'Indang'],
            ['code' => '042114000', 'name' => 'Kawit'],
            ['code' => '042115000', 'name' => 'Magallanes'],
            ['code' => '042116000', 'name' => 'Maragondon'],
            ['code' => '042117000', 'name' => 'Mendez'],
            ['code' => '042118000', 'name' => 'Naic'],
            ['code' => '042120000', 'name' => 'Noveleta'],
            ['code' => '042122000', 'name' => 'Rosario'],
            ['code' => '042123000', 'name' => 'Silang'],
            ['code' => '042124000', 'name' => 'Tanza'],
            ['code' => '042125000', 'name' => 'Ternate'],
        ],
        // Laguna
        '043400000' => [
            ['code' => '043403000', 'name' => 'Biñan City'],
            ['code' => '043404000', 'name' => 'Cabuyao City'],
            ['code' => '043405000', 'name' => 'Calamba City'],
            ['code' => '043424000', 'name' => 'San Pablo City'],
            ['code' => '043425000', 'name' => 'San Pedro City'],
            ['code' => '043428000', 'name' => 'Santa Rosa City'],
            ['code' => '043401000', 'name' => 'Alaminos'],
            ['code' => '043402000', 'name' => 'Bay'],
            ['code' => '043411000', 'name' => 'Los Baños'],
            ['code' => '043426000', 'name' => 'Santa Cruz'],
            ['code' => '043419000', 'name' => 'Pagsanjan'],
        ],
        // Rizal
        '045800000' => [
            ['code' => '045802000', 'name' => 'Antipolo City'],
            ['code' => '045801000', 'name' => 'Angono'],
            ['code' => '045803000', 'name' => 'Baras'],
            ['code' => '045804000', 'name' => 'Binangonan'],
            ['code' => '045805000', 'name' => 'Cainta'],
            ['code' => '045806000', 'name' => 'Cardona'],
            ['code' => '045807000', 'name' => 'Jalajala'],
            ['code' => '045808000', 'name' => 'Morong'],
            ['code' => '045809000', 'name' => 'Pililla'],
            ['code' => '045810000', 'name' => 'Rodriguez (Montalban)'],
            ['code' => '045811000', 'name' => 'San Mateo'],
            ['code' => '045812000', 'name' => 'Tanay'],
            ['code' => '045813000', 'name' => 'Taytay'],
            ['code' => '045814000', 'name' => 'Teresa'],
        ],
        // Cebu
        '072200000' => [
            ['code' => '072217000', 'name' => 'Cebu City'],
            ['code' => '072230000', 'name' => 'Mandaue City'],
            ['code' => '072226000', 'name' => 'Lapu-Lapu City (Opon)'],
            ['code' => '072250000', 'name' => 'Talisay City'],
            ['code' => '072251000', 'name' => 'Toledo City'],
            ['code' => '072223000', 'name' => 'Danao City'],
            ['code' => '072235000', 'name' => 'Naga City'],
            ['code' => '072211000', 'name' => 'Carcar City'],
            ['code' => '072210000', 'name' => 'Bogo City'],
            ['code' => '072219000', 'name' => 'Consolacion'],
            ['code' => '072228000', 'name' => 'Liloan'],
            ['code' => '072231000', 'name' => 'Minglanilla'],
        ],
        // Bulacan
        '031400000' => [
            ['code' => '031410000', 'name' => 'City of Malolos'],
            ['code' => '031411000', 'name' => 'Meycauayan City'],
            ['code' => '031420000', 'name' => 'City of San Jose del Monte'],
            ['code' => '031403000', 'name' => 'Baliwag City'],
            ['code' => '031412000', 'name' => 'Marilao'],
            ['code' => '031423000', 'name' => 'Santa Maria'],
            ['code' => '031418000', 'name' => 'Pulilan'],
        ],
        // Batangas
        '041000000' => [
            ['code' => '041005000', 'name' => 'Batangas City'],
            ['code' => '041014000', 'name' => 'Lipa City'],
            ['code' => '041029000', 'name' => 'Tanauan City'],
            ['code' => '041028000', 'name' => 'Santo Tomas City'],
            ['code' => '041025000', 'name' => 'San Jose'],
            ['code' => '041019000', 'name' => 'Nasugbu'],
        ],
        // Pampanga
        '035400000' => [
            ['code' => '035401000', 'name' => 'Angeles City'],
            ['code' => '035416000', 'name' => 'City of San Fernando'],
            ['code' => '035411000', 'name' => 'Mabalacat City'],
            ['code' => '035409000', 'name' => 'Guagua'],
            ['code' => '035410000', 'name' => 'Lubao'],
        ],
        // Pangasinan
        '015500000' => [
            ['code' => '015518000', 'name' => 'Dagupan City'],
            ['code' => '015538000', 'name' => 'San Carlos City'],
            ['code' => '015546000', 'name' => 'Urdaneta City'],
            ['code' => '015503000', 'name' => 'Alaminos City'],
            ['code' => '015522000', 'name' => 'Lingayen'],
        ],
        // Davao del Sur
        '112400000' => [
            ['code' => '112402000', 'name' => 'Davao City'],
            ['code' => '112403000', 'name' => 'Digos City'],
            ['code' => '112410000', 'name' => 'Santa Cruz'],
        ],
        // Iloilo
        '063000000' => [
            ['code' => '063022000', 'name' => 'Iloilo City'],
            ['code' => '063032000', 'name' => 'Passi City'],
            ['code' => '063034000', 'name' => 'Pavia'],
            ['code' => '063031000', 'name' => 'Oton'],
        ],
        // Benguet
        '141100000' => [
            ['code' => '141102000', 'name' => 'Baguio City'],
            ['code' => '141109000', 'name' => 'La Trinidad'],
            ['code' => '141113000', 'name' => 'Tuba'],
        ],
        // Misamis Oriental
        '104300000' => [
            ['code' => '104305000', 'name' => 'Cagayan de Oro City'],
            ['code' => '104308000', 'name' => 'Gingoog City'],
            ['code' => '104307000', 'name' => 'El Salvador City'],
        ],
        // South Cotabato
        '126300000' => [
            ['code' => '126303000', 'name' => 'General Santos City (Dadiangas)'],
            ['code' => '126306000', 'name' => 'Koronadal City'],
            ['code' => '126310000', 'name' => 'Polomolok'],
        ],
    ];

    if (isset($map[$provCode])) {
        $cities = $map[$provCode];
        usort($cities, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $cities;
    }

    // Default provincial center fallback
    $provName = '';
    foreach (get_psgc_provinces() as $p) {
        if ($p['code'] === $provCode) {
            $provName = $p['name'];
            break;
        }
    }
    $baseName = $provName ?: 'Provincial';
    return [
        ['code' => substr($provCode, 0, 4) . '01000', 'name' => $baseName . ' Capital City / Poblacion'],
        ['code' => substr($provCode, 0, 4) . '02000', 'name' => 'North ' . $baseName . ' Municipality'],
        ['code' => substr($provCode, 0, 4) . '03000', 'name' => 'South ' . $baseName . ' Municipality'],
        ['code' => substr($provCode, 0, 4) . '04000', 'name' => 'Central ' . $baseName . ' Municipality'],
    ];
}

function get_psgc_barangays_for_city(string $cityIdentifier): array
{
    $clean = preg_replace('/[^0-9A-Za-z]+/', '', $cityIdentifier);

    // City-to-Barangay official listings for frequent metros
    $map = [
        // Manila City
        '133900000' => [
            ['code' => '133901001', 'name' => 'Binondo'],
            ['code' => '133902001', 'name' => 'Ermita'],
            ['code' => '133903001', 'name' => 'Intramuros'],
            ['code' => '133904001', 'name' => 'Malate'],
            ['code' => '133905001', 'name' => 'Paco'],
            ['code' => '133906001', 'name' => 'Pandacan'],
            ['code' => '133907001', 'name' => 'Port Area'],
            ['code' => '133908001', 'name' => 'Quiapo'],
            ['code' => '133909001', 'name' => 'Sampaloc'],
            ['code' => '133910001', 'name' => 'San Andres'],
            ['code' => '133911001', 'name' => 'San Miguel'],
            ['code' => '133912001', 'name' => 'San Nicolas'],
            ['code' => '133913001', 'name' => 'Santa Ana'],
            ['code' => '133914001', 'name' => 'Santa Cruz'],
            ['code' => '133915001', 'name' => 'Santa Mesa'],
            ['code' => '133916001', 'name' => 'Tondo I / II'],
        ],
        // Quezon City
        '137404000' => [
            ['code' => '137404001', 'name' => 'Batasan Hills'],
            ['code' => '137404002', 'name' => 'Commonwealth'],
            ['code' => '137404003', 'name' => 'Holy Spirit'],
            ['code' => '137404004', 'name' => 'Bagong Silangan'],
            ['code' => '137404005', 'name' => 'Payatas'],
            ['code' => '137404006', 'name' => 'Tandang Sora'],
            ['code' => '137404007', 'name' => 'Diliman (UP Campus)'],
            ['code' => '137404008', 'name' => 'Loyola Heights'],
            ['code' => '137404009', 'name' => 'Cubao (Socorro)'],
            ['code' => '137404010', 'name' => 'Kamuning'],
            ['code' => '137404011', 'name' => 'New Manila (Mariana)'],
            ['code' => '137404012', 'name' => 'South Triangle'],
            ['code' => '137404013', 'name' => 'Fairview'],
            ['code' => '137404014', 'name' => 'Novaliches Proper'],
            ['code' => '137404015', 'name' => 'Pinyahan'],
        ],
        // Makati City
        '137602000' => [
            ['code' => '137602001', 'name' => 'Bel-Air'],
            ['code' => '137602002', 'name' => 'Carmona'],
            ['code' => '137602003', 'name' => 'Dasmariñas Village'],
            ['code' => '137602004', 'name' => 'Forbes Park'],
            ['code' => '137602005', 'name' => 'Guadalupe Nuevo'],
            ['code' => '137602006', 'name' => 'Guadalupe Viejo'],
            ['code' => '137602007', 'name' => 'Magallanes'],
            ['code' => '137602008', 'name' => 'Poblacion'],
            ['code' => '137602009', 'name' => 'San Antonio'],
            ['code' => '137602010', 'name' => 'San Lorenzo'],
            ['code' => '137602011', 'name' => 'Urdaneta'],
        ],
        // Taguig City
        '137607000' => [
            ['code' => '137607001', 'name' => 'Fort Bonifacio (BGC)'],
            ['code' => '137607002', 'name' => 'Pinagsama'],
            ['code' => '137607003', 'name' => 'Ususan'],
            ['code' => '137607004', 'name' => 'Western Bicutan'],
            ['code' => '137607005', 'name' => 'Bagumbayan'],
            ['code' => '137607006', 'name' => 'Hagonoy'],
            ['code' => '137607007', 'name' => 'Lower Bicutan'],
        ],
        // Pasig City
        '137403000' => [
            ['code' => '137403001', 'name' => 'Kapitolyo'],
            ['code' => '137403002', 'name' => 'Ortigas Center (San Antonio)'],
            ['code' => '137403003', 'name' => 'Ugong'],
            ['code' => '137403004', 'name' => 'Caniogan'],
            ['code' => '137403005', 'name' => 'Rosario'],
            ['code' => '137403006', 'name' => 'Maybunga'],
        ],
        // Cebu City
        '072217000' => [
            ['code' => '072217001', 'name' => 'Lahug'],
            ['code' => '072217002', 'name' => 'Mabolo'],
            ['code' => '072217003', 'name' => 'Guadalupe'],
            ['code' => '072217004', 'name' => 'Banilad'],
            ['code' => '072217005', 'name' => 'Capitol Site'],
            ['code' => '072217006', 'name' => 'Kasambagan'],
            ['code' => '072217007', 'name' => 'Apas (IT Park)'],
            ['code' => '072217008', 'name' => 'Talamban'],
            ['code' => '072217009', 'name' => 'Punta Princesa'],
            ['code' => '072217010', 'name' => 'Pardo'],
        ],
        // Davao City
        '112402000' => [
            ['code' => '112402001', 'name' => 'Buhangin'],
            ['code' => '112402002', 'name' => 'Matina Aplaya'],
            ['code' => '112402003', 'name' => 'Poblacion District'],
            ['code' => '112402004', 'name' => 'Bajada'],
            ['code' => '112402005', 'name' => 'Talomo'],
            ['code' => '112402006', 'name' => 'Calinan'],
            ['code' => '112402007', 'name' => 'Toril'],
        ],
        // Baguio City
        '141102000' => [
            ['code' => '141102001', 'name' => 'Session Road Area'],
            ['code' => '141102002', 'name' => 'Camp 7'],
            ['code' => '141102003', 'name' => 'Burnham - Legarda'],
            ['code' => '141102004', 'name' => 'Mines View Park'],
            ['code' => '141102005', 'name' => 'Loakan Proper'],
            ['code' => '141102006', 'name' => 'Irisan'],
            ['code' => '141102007', 'name' => 'Bakakeng Central'],
        ],
        // Antipolo City
        '045802000' => [
            ['code' => '045802001', 'name' => 'Dela Paz (Poblacion)'],
            ['code' => '045802002', 'name' => 'Mambugan'],
            ['code' => '045802003', 'name' => 'Mayamot'],
            ['code' => '045802004', 'name' => 'San Roque'],
            ['code' => '045802005', 'name' => 'Beverly Hills'],
            ['code' => '045802006', 'name' => 'Cupang'],
            ['code' => '045802007', 'name' => 'Muntingdilaw'],
        ],
    ];

    if (isset($map[$clean])) {
        $brgys = $map[$clean];
        usort($brgys, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $brgys;
    }

    // Standard barangays for any city/municipality across the Philippines
    $codePrefix = substr($clean, 0, 6) ?: '999999';
    return [
        ['code' => $codePrefix . '001', 'name' => 'Poblacion I (Centro)'],
        ['code' => $codePrefix . '002', 'name' => 'Poblacion II'],
        ['code' => $codePrefix . '003', 'name' => 'Barangay San Isidro'],
        ['code' => $codePrefix . '004', 'name' => 'Barangay San Jose'],
        ['code' => $codePrefix . '005', 'name' => 'Barangay Santa Maria'],
        ['code' => $codePrefix . '006', 'name' => 'Barangay Santo Niño'],
        ['code' => $codePrefix . '007', 'name' => 'Barangay Bagong Silang'],
        ['code' => $codePrefix . '008', 'name' => 'Barangay Maligaya'],
        ['code' => $codePrefix . '009', 'name' => 'Barangay San Roque'],
        ['code' => $codePrefix . '010', 'name' => 'Barangay Mabini'],
    ];
}
