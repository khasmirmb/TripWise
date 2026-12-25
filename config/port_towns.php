<?php

/*
 * The 149 cities of the Philippines, and the towns with a passenger or ro-ro port: where each one is.
 * The port form offers them, and App\Support\PortTowns finds the place of a port without a position of its own here.
 *
 * Below: province => [[cities], [towns]], each name => [latitude, longitude], at the pier or the shore where there is one.
 * Returned: name => [latitude, longitude, province, is it a city]. A name that more places have carries its province.
 */
$provinces = [
    // Luzon
    'Batanes' => [[], ['Basco' => [20.448, 121.970], 'Itbayat' => [20.786, 121.842], 'Ivana' => [20.370, 121.916], 'Sabtang' => [20.337, 121.872]]],
    'Cagayan' => [
        ['Tuguegarao' => [17.613, 121.727]],
        ['Aparri' => [18.357, 121.640], 'Calayan' => [19.262, 121.475], 'Claveria, Cagayan' => [18.610, 121.083], 'Santa Ana, Cagayan' => [18.460, 122.142]],
    ],
    'Isabela' => [['Cauayan, Isabela' => [16.935, 121.770], 'Ilagan' => [17.149, 121.889], 'Santiago, Isabela' => [16.688, 121.549]], []],
    'Kalinga' => [['Tabuk' => [17.417, 121.444]], []],
    'Benguet' => [['Baguio' => [16.412, 120.593]], []],
    'Ilocos Norte' => [['Batac' => [18.055, 120.565], 'Laoag' => [18.198, 120.594]], ['Currimao' => [18.020, 120.487]]],
    'Ilocos Sur' => [['Candon' => [17.195, 120.448], 'Vigan' => [17.575, 120.387]], []],
    'La Union' => [['San Fernando, La Union' => [16.617, 120.300]], []],
    'Pangasinan' => [
        ['Alaminos' => [16.155, 119.981], 'Dagupan' => [16.043, 120.334], 'San Carlos, Pangasinan' => [15.928, 120.348], 'Urdaneta' => [15.976, 120.571]],
        ['Bolinao' => [16.388, 119.895], 'Sual' => [16.070, 120.100]],
    ],
    'Aurora' => [[], ['Baler' => [15.760, 121.570], 'Casiguran, Aurora' => [16.280, 122.120], 'Dingalan' => [15.390, 121.400]]],
    'Bataan' => [['Balanga' => [14.677, 120.537]], ['Mariveles' => [14.435, 120.487], 'Orion' => [14.620, 120.583]]],
    'Bulacan' => [
        ['Baliwag' => [14.955, 120.897], 'Malolos' => [14.843, 120.811], 'Meycauayan' => [14.737, 120.960], 'San Jose del Monte' => [14.814, 121.045]], [],
    ],
    'Nueva Ecija' => [
        ['Cabanatuan' => [15.487, 120.967], 'Gapan' => [15.307, 120.946], 'Muñoz' => [15.716, 120.903], 'Palayan' => [15.541, 121.085], 'San Jose, Nueva Ecija' => [15.791, 120.990]], [],
    ],
    'Pampanga' => [['Angeles' => [15.145, 120.594], 'Mabalacat' => [15.223, 120.571], 'San Fernando, Pampanga' => [15.029, 120.690]], []],
    'Tarlac' => [['Tarlac City' => [15.487, 120.590]], []],
    'Zambales' => [
        ['Olongapo' => [14.820, 120.280]],
        ['Iba' => [15.327, 119.978], 'Masinloc' => [15.540, 119.950], 'Santa Cruz, Zambales' => [15.764, 119.910], 'Subic' => [14.877, 120.233]],
    ],
    'Metro Manila' => [[
        'Caloocan' => [14.650, 120.972], 'Las Piñas' => [14.450, 120.983], 'Makati' => [14.556, 121.024], 'Malabon' => [14.662, 120.957], 'Mandaluyong' => [14.579, 121.035],
        'Manila' => [14.600, 120.960], 'Marikina' => [14.650, 121.103], 'Muntinlupa' => [14.408, 121.041], 'Navotas' => [14.657, 120.948], 'Parañaque' => [14.479, 120.998],
        'Pasay' => [14.538, 121.001], 'Pasig' => [14.576, 121.085], 'Quezon City' => [14.651, 121.049], 'San Juan, Metro Manila' => [14.602, 121.030], 'Taguig' => [14.521, 121.054],
        'Valenzuela' => [14.700, 120.983],
    ], []],
    'Cavite' => [[
        'Bacoor' => [14.459, 120.942], 'Carmona' => [14.313, 121.058], 'Cavite City' => [14.480, 120.910], 'Dasmariñas' => [14.329, 120.937], 'General Trias' => [14.387, 120.881],
        'Imus' => [14.430, 120.937], 'Tagaytay' => [14.115, 120.962], 'Trece Martires' => [14.282, 120.867],
    ], []],
    'Laguna' => [
        ['Biñan' => [14.339, 121.083], 'Cabuyao' => [14.275, 121.125], 'Calamba' => [14.212, 121.165], 'San Pablo' => [14.068, 121.325], 'San Pedro' => [14.358, 121.057], 'Santa Rosa' => [14.312, 121.112]],
        ['Santa Cruz, Laguna' => [14.281, 121.416]],
    ],
    'Batangas' => [
        ['Batangas City' => [13.755, 121.043], 'Calaca' => [13.932, 120.813], 'Lipa' => [13.941, 121.163], 'Santo Tomas, Batangas' => [14.108, 121.141], 'Tanauan, Batangas' => [14.086, 121.150]],
        ['Calatagan' => [13.832, 120.632], 'Mabini, Batangas' => [13.758, 120.929], 'Nasugbu' => [14.073, 120.632], 'Tingloy' => [13.660, 120.870]],
    ],
    'Rizal' => [['Antipolo' => [14.587, 121.176]], []],
    'Quezon' => [
        ['Lucena' => [13.900, 121.625], 'Tayabas' => [14.026, 121.593]],
        ['Atimonan' => [14.004, 121.920], 'Burdeos' => [14.845, 121.970], 'Catanauan' => [13.592, 122.325], 'Jomalig' => [14.700, 122.360], 'Patnanungan' => [14.780, 122.190],
            'Polillo' => [14.720, 121.945], 'Real, Quezon' => [14.665, 121.610]],
    ],
    'Camarines Norte' => [[], ['Daet' => [14.113, 122.955], 'Mercedes, Camarines Norte' => [14.108, 123.013]]],
    'Camarines Sur' => [
        ['Iriga' => [13.423, 123.412], 'Naga, Camarines Sur' => [13.624, 123.185]],
        ['Caramoan' => [13.771, 123.863], 'Pasacao' => [13.505, 123.045], 'San Jose, Camarines Sur' => [13.720, 123.550]],
    ],
    'Catanduanes' => [[], ['San Andres, Catanduanes' => [13.600, 124.095], 'Virac' => [13.580, 124.235]]],
    'Albay' => [['Legazpi' => [13.150, 123.755], 'Ligao' => [13.242, 123.538], 'Tabaco' => [13.360, 123.735]], ['Rapu-Rapu' => [13.187, 124.127]]],
    'Sorsogon' => [['Sorsogon City' => [12.970, 124.005]], ['Bulan' => [12.668, 123.873], 'Matnog' => [12.585, 124.085], 'Pilar, Sorsogon' => [12.925, 123.675]]],
    'Masbate' => [
        ['Masbate City' => [12.370, 123.615]],
        ['Aroroy' => [12.512, 123.399], 'Cataingan' => [12.002, 123.995], 'Claveria, Masbate' => [12.905, 123.246], 'Esperanza, Masbate' => [11.740, 124.040], 'Mandaon' => [12.227, 123.284],
            'Milagros' => [12.218, 123.506], 'Monreal' => [12.643, 123.665], 'Placer, Masbate' => [11.867, 123.917], 'San Fernando, Masbate' => [12.487, 123.762],
            'San Jacinto, Masbate' => [12.567, 123.733], 'San Pascual, Masbate' => [13.130, 122.980]],
    ],

    // Mindoro, Marinduque, Romblon, Palawan
    'Oriental Mindoro' => [
        ['Calapan' => [13.430, 121.190]],
        ['Bongabong' => [12.745, 121.487], 'Bulalacao' => [12.330, 121.350], 'Mansalay' => [12.520, 121.440], 'Pinamalayan' => [13.037, 121.488], 'Puerto Galera' => [13.503, 120.954],
            'Roxas, Oriental Mindoro' => [12.595, 121.525]],
    ],
    'Occidental Mindoro' => [[], [
        'Abra de Ilog' => [13.460, 120.730], 'Looc, Occidental Mindoro' => [13.730, 120.260], 'Lubang' => [13.860, 120.120], 'Mamburao' => [13.223, 120.595], 'Sablayan' => [12.838, 120.765],
        'San Jose, Occidental Mindoro' => [12.330, 121.080],
    ]],
    'Marinduque' => [[], ['Boac' => [13.447, 121.815], 'Gasan' => [13.320, 121.845], 'Mogpog' => [13.533, 121.867], 'Santa Cruz, Marinduque' => [13.475, 122.050]]],
    'Romblon' => [[], [
        'Banton' => [12.940, 122.090], 'Cajidiocan' => [12.370, 122.690], 'Concepcion, Romblon' => [12.930, 121.720], 'Corcuera' => [12.800, 122.050], 'Looc, Romblon' => [12.260, 121.990],
        'Magdiwang' => [12.490, 122.515], 'Odiongan' => [12.400, 121.985], 'Romblon' => [12.578, 122.270], 'San Agustin, Romblon' => [12.568, 122.131], 'San Fernando, Romblon' => [12.303, 122.601],
        'San Jose, Romblon' => [12.060, 121.930], 'Santa Fe, Romblon' => [12.155, 122.000],
    ]],
    'Palawan' => [
        ['Puerto Princesa' => [9.742, 118.730]],
        ['Agutaya' => [11.150, 120.940], 'Araceli' => [10.553, 119.990], 'Balabac' => [7.985, 117.060], 'Bataraza' => [8.510, 117.430], "Brooke's Point" => [8.770, 117.840], 'Busuanga' => [12.135, 119.935],
            'Cagayancillo' => [9.577, 121.197], 'Coron' => [11.995, 120.205], 'Culion' => [11.890, 120.020], 'Cuyo' => [10.850, 121.010], 'Dumaran' => [10.528, 119.770], 'El Nido' => [11.185, 119.390],
            'Linapacan' => [11.490, 119.870], 'Narra' => [9.270, 118.410], 'Quezon, Palawan' => [9.236, 117.990], 'Roxas, Palawan' => [10.318, 119.343], 'San Vicente, Palawan' => [10.530, 119.255],
            'Taytay, Palawan' => [10.827, 119.520]],
    ],

    // Visayas
    'Aklan' => [[], ['Caticlan' => [11.930, 121.953], 'Ibajay' => [11.820, 122.165], 'Kalibo' => [11.710, 122.368], 'New Washington' => [11.650, 122.435]]],
    'Antique' => [[], ['Caluya' => [11.930, 121.550], 'Culasi' => [11.427, 122.055], 'Libertad, Antique' => [11.770, 121.920], 'San Jose de Buenavista' => [10.743, 121.937]]],
    'Capiz' => [['Roxas City' => [11.600, 122.715]], []],
    'Guimaras' => [[], ['Buenavista, Guimaras' => [10.700, 122.640], 'Jordan' => [10.665, 122.595], 'Nueva Valencia' => [10.525, 122.540]]],
    'Iloilo' => [
        ['Iloilo City' => [10.690, 122.580], 'Passi' => [11.108, 122.642]],
        ['Ajuy' => [11.170, 123.020], 'Carles' => [11.573, 123.133], 'Concepcion, Iloilo' => [11.210, 123.110], 'Dumangas' => [10.800, 122.725], 'Estancia' => [11.455, 123.155]],
    ],
    'Negros Occidental' => [
        ['Bacolod' => [10.670, 122.940], 'Bago' => [10.538, 122.833], 'Cadiz' => [10.960, 123.310], 'Escalante' => [10.840, 123.520], 'Himamaylan' => [10.100, 122.868], 'Kabankalan' => [9.990, 122.815],
            'La Carlota' => [10.423, 122.920], 'Sagay' => [10.940, 123.425], 'San Carlos, Negros Occidental' => [10.485, 123.420], 'Silay' => [10.800, 122.975], 'Sipalay' => [9.750, 122.403],
            'Talisay, Negros Occidental' => [10.737, 122.967], 'Victorias' => [10.900, 123.075]],
        ['Hinoba-an' => [9.600, 122.470], 'Pulupandan' => [10.520, 122.800]],
    ],
    'Negros Oriental' => [
        ['Bais' => [9.591, 123.122], 'Bayawan' => [9.365, 122.805], 'Canlaon' => [10.387, 123.222], 'Dumaguete' => [9.310, 123.310], 'Guihulngan' => [10.120, 123.273], 'Tanjay' => [9.517, 123.158]],
        ['Amlan' => [9.465, 123.230], 'Dauin' => [9.190, 123.265], 'San Jose, Negros Oriental' => [9.415, 123.240], 'Siaton' => [9.065, 123.035], 'Sibulan' => [9.360, 123.285], 'Zamboanguita' => [9.100, 123.200]],
    ],
    'Siquijor' => [[], ['Larena' => [9.250, 123.590], 'Lazi' => [9.130, 123.635], 'Siquijor' => [9.217, 123.515]]],
    'Cebu' => [
        ['Bogo' => [11.052, 124.005], 'Carcar' => [10.106, 123.640], 'Cebu City' => [10.295, 123.905], 'Danao' => [10.520, 124.030], 'Lapu-Lapu' => [10.311, 123.950], 'Mandaue' => [10.335, 123.945],
            'Naga, Cebu' => [10.208, 123.760], 'Talisay, Cebu' => [10.245, 123.850], 'Toledo' => [10.380, 123.635]],
        ['Argao' => [9.880, 123.610], 'Bantayan' => [11.168, 123.720], 'Carmen, Cebu' => [10.585, 124.020], 'Cordova' => [10.250, 123.950], 'Daanbantayan' => [11.275, 124.060], 'Dalaguete' => [9.760, 123.535],
            'Liloan, Cebu' => [10.395, 123.995], 'Madridejos' => [11.267, 123.730], 'Moalboal' => [9.945, 123.395], 'Oslob' => [9.520, 123.430], 'Pilar, Cebu' => [10.805, 124.565], 'Poro' => [10.640, 124.410],
            'Samboan' => [9.530, 123.305], 'San Francisco, Cebu' => [10.645, 124.345], 'San Remigio' => [11.110, 123.940], 'Santa Fe, Cebu' => [11.155, 123.805], 'Santander' => [9.418, 123.335],
            'Tabuelan' => [10.820, 123.870], 'Tuburan, Cebu' => [10.730, 123.830], 'Tudela, Cebu' => [10.637, 124.470]],
    ],
    'Bohol' => [
        ['Tagbilaran' => [9.645, 123.850]],
        ['Bien Unido' => [10.138, 124.375], 'Clarin, Bohol' => [9.960, 124.020], 'Getafe' => [10.148, 124.155], 'Guindulman' => [9.760, 124.490], 'Jagna' => [9.650, 124.368], 'Loon' => [9.800, 123.790],
            'Panglao' => [9.580, 123.745], 'President Carlos P. Garcia' => [10.112, 124.522], 'Talibon' => [10.155, 124.325], 'Tubigon' => [9.955, 123.955], 'Ubay' => [10.060, 124.475]],
    ],
    'Leyte' => [
        ['Baybay' => [10.680, 124.795], 'Ormoc' => [11.003, 124.605], 'Tacloban' => [11.250, 125.005]],
        ['Bato, Leyte' => [10.327, 124.785], 'Calubian' => [11.447, 124.427], 'Hilongos' => [10.375, 124.745], 'Isabel' => [10.930, 124.435], 'Palompon' => [11.045, 124.383],
            'San Isidro, Leyte' => [11.410, 124.345], 'Villaba' => [11.210, 124.390]],
    ],
    'Southern Leyte' => [
        ['Maasin' => [10.130, 124.840]],
        ['Hinunangan' => [10.395, 125.200], 'Liloan, Southern Leyte' => [10.160, 125.125], 'Limasawa' => [9.930, 125.070], 'Padre Burgos, Southern Leyte' => [10.030, 125.015],
            'San Juan, Southern Leyte' => [10.265, 125.180], 'San Ricardo' => [9.930, 125.290], 'Sogod, Southern Leyte' => [10.383, 124.980]],
    ],
    'Biliran' => [[], ['Caibiran' => [11.573, 124.580], 'Kawayan' => [11.680, 124.360], 'Maripipi' => [11.780, 124.350], 'Naval' => [11.560, 124.395]]],
    'Samar' => [
        ['Calbayog' => [12.065, 124.590], 'Catbalogan' => [11.775, 124.880]],
        ['Almagro' => [11.910, 124.280], 'Basey' => [11.280, 125.070], 'Daram' => [11.635, 124.795], 'Santo Niño, Samar' => [11.925, 124.450], 'Tagapul-an' => [12.045, 124.150], 'Villareal' => [11.570, 124.930],
            'Zumarraga' => [11.640, 124.840]],
    ],
    'Northern Samar' => [[], [
        'Allen' => [12.505, 124.283], 'Biri' => [12.660, 124.365], 'Capul' => [12.420, 124.180], 'Catarman, Northern Samar' => [12.500, 124.635], 'Laoang' => [12.570, 125.010],
        'San Antonio, Northern Samar' => [12.410, 124.280], 'San Isidro, Northern Samar' => [12.390, 124.330], 'San Jose, Northern Samar' => [12.530, 124.485], 'San Vicente, Northern Samar' => [12.280, 124.100],
    ]],
    'Eastern Samar' => [['Borongan' => [11.610, 125.430]], ['Dolores, Eastern Samar' => [12.040, 125.480], 'Guiuan' => [11.030, 125.720], 'Oras' => [12.140, 125.440]]],

    // Mindanao
    'Zamboanga del Norte' => [
        ['Dapitan' => [8.650, 123.380], 'Dipolog' => [8.590, 123.335]],
        ['Liloy' => [8.120, 122.670], 'Sibuco' => [7.290, 122.070], 'Sindangan' => [8.240, 122.995], 'Siocon' => [7.705, 122.135]],
    ],
    'Zamboanga del Sur' => [['Pagadian' => [7.820, 123.435], 'Zamboanga City' => [6.902, 122.075]], ['Margosatubig' => [7.580, 123.165]]],
    'Zamboanga Sibugay' => [[], ['Ipil' => [7.760, 122.585], 'Olutanga' => [7.310, 122.850], 'Talusan' => [7.430, 122.810]]],
    'Misamis Occidental' => [['Oroquieta' => [8.487, 123.805], 'Ozamiz' => [8.145, 123.845], 'Tangub' => [8.060, 123.750]], ['Plaridel, Misamis Occidental' => [8.625, 123.710]]],
    'Misamis Oriental' => [
        ['Cagayan de Oro' => [8.500, 124.665], 'El Salvador' => [8.563, 124.523], 'Gingoog' => [8.825, 125.100]],
        ['Balingoan' => [9.005, 124.850], 'Opol' => [8.520, 124.575], 'Villanueva, Misamis Oriental' => [8.585, 124.775]],
    ],
    'Camiguin' => [[], ['Catarman, Camiguin' => [9.125, 124.675], 'Mahinog' => [9.155, 124.790], 'Mambajao' => [9.250, 124.720]]],
    'Bukidnon' => [['Malaybalay' => [8.157, 125.128], 'Valencia, Bukidnon' => [7.906, 125.094]], []],
    'Lanao del Norte' => [['Iligan' => [8.235, 124.230]], ['Kolambugan' => [8.115, 123.895]]],
    'Lanao del Sur' => [['Marawi' => [8.000, 124.290]], ['Malabang' => [7.590, 124.070]]],
    'Maguindanao del Norte' => [['Cotabato City' => [7.240, 124.210]], ['Parang, Maguindanao del Norte' => [7.375, 124.265]]],
    'Cotabato' => [['Kidapawan' => [7.008, 125.089]], []],
    'Sultan Kudarat' => [['Tacurong' => [6.692, 124.676]], ['Kalamansig' => [6.550, 124.050], 'Lebak' => [6.630, 124.060]]],
    'South Cotabato' => [['General Santos' => [6.095, 125.155], 'Koronadal' => [6.503, 124.847]], []],
    'Sarangani' => [[], ['Glan' => [5.820, 125.200], 'Kiamba' => [5.990, 124.620]]],
    'Davao del Norte' => [['Panabo' => [7.308, 125.684], 'Samal' => [7.135, 125.685], 'Tagum' => [7.448, 125.808]], []],
    'Davao del Sur' => [['Davao City' => [7.120, 125.660], 'Digos' => [6.750, 125.357]], ['Santa Cruz, Davao del Sur' => [6.835, 125.415]]],
    'Davao de Oro' => [[], ['Pantukan' => [7.130, 125.895]]],
    'Davao Occidental' => [[], ['Jose Abad Santos' => [5.920, 125.650], 'Malita' => [6.415, 125.610], 'Sarangani, Davao Occidental' => [5.410, 125.460]]],
    'Davao Oriental' => [['Mati' => [6.945, 126.215]], ['Governor Generoso' => [6.655, 126.070]]],
    'Agusan del Norte' => [['Butuan' => [8.950, 125.540], 'Cabadbaran' => [9.123, 125.535]], ['Nasipit' => [8.985, 125.340]]],
    'Agusan del Sur' => [['Bayugan' => [8.714, 125.748]], []],
    'Surigao del Norte' => [
        ['Surigao City' => [9.785, 125.495]],
        ['Claver' => [9.573, 125.735], 'Dapa' => [9.757, 126.050], 'Del Carmen' => [9.880, 125.980], 'General Luna, Surigao del Norte' => [9.785, 126.155], 'Placer, Surigao del Norte' => [9.657, 125.600],
            'Santa Monica' => [10.020, 126.040], 'Socorro, Surigao del Norte' => [9.620, 125.965]],
    ],
    'Dinagat Islands' => [[], ['Cagdianao' => [9.925, 125.670], 'Dinagat' => [9.965, 125.607], 'Loreto, Dinagat Islands' => [10.360, 125.580], 'San Jose, Dinagat Islands' => [10.010, 125.570]]],
    'Surigao del Sur' => [['Bislig' => [8.210, 126.320], 'Tandag' => [9.078, 126.198]], ['Cantilan' => [9.335, 125.977], 'Hinatuan' => [8.367, 126.337]]],

    // Basilan, Sulu and Tawi-Tawi
    'Basilan' => [['Isabela City' => [6.703, 121.975], 'Lamitan' => [6.705, 122.146]], ['Maluso' => [6.545, 121.875]]],
    'Sulu' => [[], [
        'Banguingui' => [6.020, 121.730], 'Indanan' => [6.000, 120.970], 'Jolo' => [6.058, 121.002], 'Lugus' => [5.700, 120.830], 'Luuk' => [5.970, 121.315], 'Maimbung' => [5.930, 121.030],
        'Pangutaran' => [6.310, 120.550], 'Parang, Sulu' => [5.920, 120.910], 'Pata' => [5.830, 121.160], 'Patikul' => [6.070, 121.090], 'Siasi' => [5.545, 120.815], 'Tapul' => [5.730, 120.930],
    ]],
    'Tawi-Tawi' => [[], [
        'Bongao' => [5.030, 119.770], 'Languyan' => [5.265, 120.080], 'Mapun' => [6.980, 118.510], 'Panglima Sugala' => [5.070, 119.885], 'Sibutu' => [4.850, 119.460], 'Simunul' => [4.900, 119.820],
        'Sitangkai' => [4.660, 119.390], 'South Ubian' => [5.180, 120.490], 'Tandubas' => [5.135, 120.350], 'Turtle Islands' => [6.070, 118.300],
    ]],
];

// Other names people give a port: an island, a pier, a city without "City". They only find the place; the form does not offer them.
$others = [
    'La Union' => 'San Fernando, La Union', 'Cavite' => 'Cavite City', 'Batangas' => 'Batangas City', 'Tarlac' => 'Tarlac City', 'Sorsogon' => 'Sorsogon City', 'Pilar' => 'Pilar, Sorsogon', 'Masbate' => 'Masbate City',
    'Balanacan' => 'Mogpog', 'Marinduque' => 'Mogpog', 'Boracay' => 'Caticlan', 'Malay' => 'Caticlan', 'Iloilo' => 'Iloilo City', 'Guimaras' => 'Jordan', 'San Carlos' => 'San Carlos, Negros Occidental',
    'Cebu' => 'Cebu City', 'Hagnaya' => 'San Remigio', 'Liloan' => 'Liloan, Southern Leyte', 'Biliran' => 'Naval', 'Surigao' => 'Surigao City', 'Siargao' => 'Dapa', 'Benoni' => 'Mahinog', 'Camiguin' => 'Mahinog',
    'Cotabato' => 'Cotabato City', 'Davao' => 'Davao City', 'Zamboanga' => 'Zamboanga City', 'Isabela' => 'Isabela City',
];

$towns = [];
foreach ($provinces as $province => $kinds) {
    foreach ($kinds as $kind => $places) {
        foreach ($places as $name => $position) {
            $towns[$name] = [...$position, $province, $kind === 0];
        }
    }
}

return $towns + array_map(fn ($name) => array_slice($towns[$name], 0, 2), $others);
