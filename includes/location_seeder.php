<?php
/**
 * Location seeder — Country / State / City / Area (India — full state/city coverage)
 * Safe by default: seeds only when master_countries is empty.
 * Use force=true to insert any missing states/cities/areas.
 */

require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/location_seeder_areas.php';

/**
 * Compact city list helper: string names → [{name}]
 * Merges overlay areas + full default localities for every city (not major-only).
 *
 * @param array<int, string|array{name:string, areas?:array<int,string>}> $items
 * @param array<string, array<int, string>> $areasByCity city name => areas
 * @return array<int, array{name:string, areas?:array<int,string>}>
 */
function locationSeederNormalizeCities(array $items, array $areasByCity = [], string $stateName = ''): array
{
    $byKey = [];
    foreach ($items as $item) {
        $row = null;
        if (is_string($item)) {
            $name = trim($item);
            if ($name !== '') {
                $row = ['name' => $name];
            }
        } elseif (is_array($item) && !empty($item['name'])) {
            $row = ['name' => trim((string) $item['name'])];
            if (!empty($item['areas']) && is_array($item['areas'])) {
                $row['areas'] = array_values(array_filter(array_map('trim', $item['areas'])));
            }
        }
        if ($row === null || $row['name'] === '') {
            continue;
        }
        $key = strtolower($row['name']);
        // Prefer entry that has areas if duplicate name appears
        if (!isset($byKey[$key]) || (!empty($row['areas']) && empty($byKey[$key]['areas']))) {
            $byKey[$key] = $row;
        } elseif (!empty($row['areas']) && !empty($byKey[$key]['areas'])) {
            $byKey[$key]['areas'] = array_values(array_unique(array_merge($byKey[$key]['areas'], $row['areas'])));
        }
    }

    // Merge city-wise areas overlay (case-insensitive city match)
    $overlay = [];
    foreach ($areasByCity as $cityName => $areas) {
        $overlay[strtolower(trim((string) $cityName))] = array_values(array_filter(array_map('trim', (array) $areas)));
    }

    // Every city: real overlay + practical town base (city-wise full coverage)
    $townBase = function_exists('locationSeederTownBaseAreas')
        ? locationSeederTownBaseAreas($stateName)
        : [];
    foreach ($byKey as $key => &$cityRow) {
        $existing = $cityRow['areas'] ?? [];
        $extra = $overlay[$key] ?? [];
        $cityRow['areas'] = array_values(array_unique(array_merge($existing, $extra, $townBase)));
    }
    unset($cityRow);

    return array_values($byKey);
}

/**
 * Full India location dataset — all states/UTs + comprehensive cities.
 */
function locationSeederDataset(): array
{
    $states = [
        'Andaman and Nicobar Islands' => [
            'Port Blair', 'Diglipur', 'Mayabunder', 'Rangat', 'Car Nicobar', 'Campbell Bay',
        ],
        'Andhra Pradesh' => [
            'Visakhapatnam', 'Vijayawada', 'Guntur', 'Nellore', 'Kurnool', 'Rajahmundry', 'Tirupati',
            'Kakinada', 'Kadapa', 'Anantapur', 'Eluru', 'Ongole', 'Nandyal', 'Machilipatnam',
            'Adoni', 'Tenali', 'Proddatur', 'Chittoor', 'Hindupur', 'Bhimavaram', 'Madanapalle',
            'Srikakulam', 'Guntakal', 'Dharmavaram', 'Gudivada', 'Narasaraopet', 'Tadepalligudem',
            'Tadipatri', 'Amaravati', 'Chirala', 'Vizianagaram', 'Yemmiganur', 'Kadiri', 'Chilakaluripet',
        ],
        'Arunachal Pradesh' => [
            'Itanagar', 'Naharlagun', 'Pasighat', 'Tawang', 'Ziro', 'Bomdila', 'Tezu', 'Aalo',
            'Changlang', 'Khonsa', 'Roing', 'Daporijo', 'Anini', 'Seppa',
        ],
        'Assam' => [
            'Guwahati', 'Silchar', 'Dibrugarh', 'Jorhat', 'Nagaon', 'Tinsukia', 'Tezpur', 'Bongaigaon',
            'Karimganj', 'Sivasagar', 'Goalpara', 'Barpeta', 'Dhubri', 'North Lakhimpur', 'Diphu',
            'Haflong', 'Golaghat', 'Nalbari', 'Mangaldoi', 'Kokrajhar', 'Morigaon', 'Hojai',
        ],
        'Bihar' => [
            'Patna', 'Gaya', 'Bhagalpur', 'Muzaffarpur', 'Purnia', 'Darbhanga', 'Bihar Sharif',
            'Arrah', 'Begusarai', 'Katihar', 'Munger', 'Chhapra', 'Danapur', 'Saharsa', 'Sasaram',
            'Hajipur', 'Dehri', 'Siwan', 'Motihari', 'Nawada', 'Bagaha', 'Buxar', 'Kishanganj',
            'Sitamarhi', 'Jamalpur', 'Jehanabad', 'Aurangabad', 'Lakhisarai', 'Madhubani', 'Samastipur',
            'Bettiah', 'Supaul', 'Gopalganj', 'Madhepura', 'Sheikhpura', 'Araria', 'Bhabua',
        ],
        'Chandigarh' => [
            [
                'name' => 'Chandigarh',
                'areas' => ['Sector 17', 'Sector 22', 'Sector 35', 'Sector 43', 'Industrial Area', 'Manimajra'],
            ],
        ],
        'Chhattisgarh' => [
            'Raipur', 'Bhilai', 'Bilaspur', 'Korba', 'Durg', 'Rajnandgaon', 'Raigarh', 'Jagdalpur',
            'Ambikapur', 'Dhamtari', 'Mahasamund', 'Chirmiri', 'Dongargarh', 'Kanker', 'Kondagaon',
            'Bemetara', 'Mungeli', 'Balod', 'Sukma', 'Surajpur', 'Janjgir', 'Kawardha',
        ],
        'Dadra and Nagar Haveli and Daman and Diu' => [
            'Daman', 'Diu', 'Silvassa', 'Amli', 'Naroli', 'Khanvel',
        ],
        'Delhi' => [
            [
                'name' => 'New Delhi',
                'areas' => [
                    'Connaught Place', 'Karol Bagh', 'Saket', 'Dwarka', 'Rohini', 'Laxmi Nagar',
                    'Mayur Vihar', 'Janakpuri', 'Vasant Kunj', 'Okhla', 'Shahdara', 'Pitampura',
                ],
            ],
            'Central Delhi', 'East Delhi', 'North Delhi', 'North East Delhi', 'North West Delhi',
            'Shahdara', 'South Delhi', 'South East Delhi', 'South West Delhi', 'West Delhi',
        ],
        'Goa' => [
            'Panaji', 'Margao', 'Vasco da Gama', 'Mapusa', 'Ponda', 'Bicholim', 'Curchorem',
            'Canacona', 'Quepem', 'Sanguem', 'Pernem',
        ],
        'Gujarat' => [
            [
                'name' => 'Ahmedabad',
                'areas' => [
                    'Navrangpura', 'Satellite', 'Bopal', 'SG Highway', 'Maninagar', 'Chandkheda',
                    'Gota', 'Vastrapur', 'Prahlad Nagar', 'Thaltej', 'Naroda', 'Vatva', 'Isanpur',
                    'Bapunagar', 'Odhav', 'Paldi', 'Naranpura', 'Sabarmati',
                ],
            ],
            [
                'name' => 'Surat',
                'areas' => ['Adajan', 'Vesu', 'Varachha', 'Katargam', 'Athwa', 'Piplod', 'Pal', 'Udhna', 'Sachin'],
            ],
            [
                'name' => 'Vadodara',
                'areas' => ['Alkapuri', 'Fatehgunj', 'Gotri', 'Manjalpur', 'Akota', 'Karelibaug', 'Makarpura'],
            ],
            [
                'name' => 'Rajkot',
                'areas' => ['Kalawad Road', 'University Road', 'Gondal Road', 'Mavdi', '150 Feet Ring Road'],
            ],
            [
                'name' => 'Gandhinagar',
                'areas' => ['Sector 21', 'Infocity', 'Kudasan', 'Gift City', 'Sargasan'],
            ],
            'Bhavnagar', 'Jamnagar', 'Junagadh', 'Anand', 'Nadiad', 'Mehsana', 'Morbi', 'Bharuch',
            'Vapi', 'Navsari', 'Valsad', 'Porbandar', 'Gandhidham', 'Bhuj', 'Surendranagar',
            'Godhra', 'Palanpur', 'Patan', 'Veraval', 'Botad', 'Amreli', 'Dahod', 'Himmatnagar',
            'Modasa', 'Kalol', 'Unjha', 'Visnagar', 'Sidhpur', 'Deesa', 'Kadi', 'Sanand',
            'Dholka', 'Bavla', 'Viramgam', 'Ankleshwar', 'Jambusar', 'Bharuch', 'Zagadia',
            'Rajpipla', 'Vyara', 'Bardoli', 'Mandvi', 'Mundra', 'Anjar', 'Bhachau', 'Rapar',
            'Gondal', 'Jetpur', 'Dhoraji', 'Upleta', 'Wankaner', 'Halvad', 'Dhrangadhra',
            'Limbdi', 'Chotila', 'Jasdan', 'Gariadhar', 'Mahuva', 'Palitana', 'Sihor',
            'Talaja', 'Una', 'Kodinar', 'Dwarka', 'Khambhalia', 'Jamjodhpur', 'Lalpur',
            'Mangrol', 'Keshod', 'Manavadar', 'Vanthali', 'Visavadar', 'Dhoraji',
            'Idar', 'Khedbrahma', 'Prantij', 'Talod', 'Bayad', 'Malpur', 'Meghraj',
            'Dahod', 'Jhalod', 'Limkheda', 'Devgadh Baria', 'Santrampur', 'Kadana',
            'Lunawada', 'Balasinor', 'Kapadvanj', 'Thasra', 'Mahudha', 'Kathlal',
            'Petlad', 'Borsad', 'Khambhat', 'Sojitra', 'Umreth', 'Anklav',
            'Dabhoi', 'Padra', 'Savli', 'Karjan', 'Shinor', 'Chhota Udepur',
            'Halol', 'Kalol (Panchmahal)', 'Ghoghamba', 'Shehera', 'Morva Hadaf',
            'Vagra', 'Amod', 'Hansot', 'Valia', 'Jhagadia',
            'Chikhli', 'Gandevi', 'Jalalpore', 'Khergam', 'Bansda',
            'Pardi', 'Umbergaon', 'Dharampur', 'Kaprada', 'Vapi',
            'Olpad', 'Kamrej', 'Palsana', 'Mandvi (Surat)', 'Mahuva (Surat)', 'Umarpada',
            'Kodinar', 'Sutrapada', 'Talala', 'Mendarda', 'Malia Hatina',
            'Kutiyana', 'Ranavav', 'Bhanvad', 'Kalyanpur', 'Okhamandal',
        ],
        'Haryana' => [
            [
                'name' => 'Gurugram',
                'areas' => ['Cyber City', 'Sohna Road', 'Sector 49', 'DLF Phase 3', 'Golf Course Road', 'Manesar'],
            ],
            'Faridabad', 'Panipat', 'Ambala', 'Yamunanagar', 'Rohtak', 'Hisar', 'Karnal',
            'Sonipat', 'Panchkula', 'Bhiwani', 'Sirsa', 'Bahadurgarh', 'Jind', 'Thanesar',
            'Kaithal', 'Rewari', 'Palwal', 'Narnaul', 'Hansi', 'Fatehabad', 'Gohana',
            'Tohana', 'Narwana', 'Mandi Dabwali', 'Charkhi Dadri', 'Shahbad', 'Pehowa',
            'Assandh', 'Samalkha', 'Nilokheri', 'Gharaunda', 'Indri', 'Ladwa',
        ],
        'Himachal Pradesh' => [
            'Shimla', 'Dharamshala', 'Solan', 'Mandi', 'Kullu', 'Manali', 'Hamirpur', 'Una',
            'Bilaspur', 'Chamba', 'Nahan', 'Palampur', 'Kangra', 'Sundernagar', 'Baddi',
            'Nalagarh', 'Paonta Sahib', 'Rampur', 'Keylong', 'Reckong Peo', 'Dalhousie',
        ],
        'Jammu and Kashmir' => [
            'Srinagar', 'Jammu', 'Anantnag', 'Baramulla', 'Sopore', 'Kathua', 'Udhampur',
            'Rajouri', 'Poonch', 'Kupwara', 'Pulwama', 'Budgam', 'Ganderbal', 'Bandipora',
            'Kulgam', 'Shopian', 'Samba', 'Reasi', 'Ramban', 'Doda', 'Kishtwar',
        ],
        'Jharkhand' => [
            'Ranchi', 'Jamshedpur', 'Dhanbad', 'Bokaro Steel City', 'Deoghar', 'Hazaribagh',
            'Giridih', 'Ramgarh', 'Phusro', 'Medininagar', 'Chaibasa', 'Dumka', 'Sahibganj',
            'Gumla', 'Lohardaga', 'Chatra', 'Koderma', 'Pakur', 'Godda', 'Jamtara',
            'Simdega', 'Latehar', 'Garhwa', 'Kharsawan', 'Saraikela',
        ],
        'Karnataka' => [
            [
                'name' => 'Bengaluru',
                'areas' => [
                    'Whitefield', 'Electronic City', 'Koramangala', 'Indiranagar', 'HSR Layout',
                    'Jayanagar', 'Malleshwaram', 'Yelahanka', 'Hebbal', 'Marathahalli',
                ],
            ],
            'Mysuru', 'Mangaluru', 'Hubballi', 'Belagavi', 'Kalaburagi', 'Ballari', 'Vijayapura',
            'Shivamogga', 'Tumakuru', 'Raichur', 'Bidar', 'Hosapete', 'Gadag', 'Udupi',
            'Robertsonpet', 'Bhadravati', 'Chitradurga', 'Hassan', 'Mandya', 'Chikkamagaluru',
            'Gangavati', 'Bagalkot', 'Ranebennuru', 'Davanagere', 'Kolar', 'Chikkaballapur',
            'Ramanagara', 'Kodagu', 'Madikeri', 'Karwar', 'Sirsi', 'Yadgir', 'Koppal',
            'Haveri', 'Dharwad', 'Gokak', 'Ilkal', 'Sindhanur', 'Sagar', 'Tiptur',
        ],
        'Kerala' => [
            [
                'name' => 'Kochi',
                'areas' => ['Ernakulam', 'Kakkanad', 'Edappally', 'Fort Kochi', 'Vyttila', 'Aluva'],
            ],
            'Thiruvananthapuram', 'Kozhikode', 'Thrissur', 'Kollam', 'Kannur', 'Alappuzha',
            'Kottayam', 'Palakkad', 'Malappuram', 'Manjeri', 'Thalassery', 'Ponnani',
            'Vadakara', 'Kanhangad', 'Kasaragod', 'Kayamkulam', 'Nedumangad', 'Neyyattinkara',
            'Tirur', 'Changanassery', 'Punalur', 'Nilambur', 'Perinthalmanna', 'Kodungallur',
            'Guruvayur', 'Idukki', 'Pathanamthitta', 'Muvattupuzha', 'Thodupuzha',
        ],
        'Ladakh' => [
            'Leh', 'Kargil', 'Diskit', 'Nubra', 'Nyoma', 'Padum',
        ],
        'Lakshadweep' => [
            'Kavaratti', 'Agatti', 'Amini', 'Andrott', 'Minicoy', 'Kalpeni',
            'Kadmat', 'Kiltan', 'Chetlat', 'Bitra',
        ],
        'Madhya Pradesh' => [
            [
                'name' => 'Indore',
                'areas' => ['Vijay Nagar', 'Palasia', 'Rajendra Nagar', 'AB Road', 'Scheme 54', 'Sudama Nagar'],
            ],
            'Bhopal', 'Jabalpur', 'Gwalior', 'Ujjain', 'Sagar', 'Dewas', 'Satna', 'Ratlam',
            'Rewa', 'Murwara', 'Singrauli', 'Burhanpur', 'Khandwa', 'Bhind', 'Chhindwara',
            'Guna', 'Shivpuri', 'Vidisha', 'Chhatarpur', 'Damoh', 'Mandsaur', 'Khargone',
            'Neemuch', 'Pithampur', 'Hoshangabad', 'Itarsi', 'Sehore', 'Betul', 'Seoni',
            'Datia', 'Nagda', 'Dhar', 'Mandla', 'Balaghat', 'Tikamgarh', 'Shahdol',
            'Morena', 'Sheopur', 'Ashoknagar', 'Raisen', 'Narsinghpur', 'Katni', 'Anuppur',
            'Umariya', 'Dindori', 'Alirajpur', 'Barwani', 'Jhabua', 'Agar Malwa',
        ],
        'Maharashtra' => [
            [
                'name' => 'Mumbai',
                'areas' => [
                    'Andheri', 'Bandra', 'Dadar', 'Powai', 'Goregaon', 'Borivali', 'Malad',
                    'Kurla', 'Chembur', 'Colaba', 'Worli', 'BKC',
                ],
            ],
            [
                'name' => 'Pune',
                'areas' => ['Hinjewadi', 'Baner', 'Kothrud', 'Hadapsar', 'Wakad', 'Kharadi', 'Viman Nagar'],
            ],
            'Nagpur', 'Nashik', 'Aurangabad', 'Thane', 'Kalyan', 'Dombivli', 'Navi Mumbai',
            'Solapur', 'Amravati', 'Kolhapur', 'Nanded', 'Sangli', 'Jalgaon', 'Akola',
            'Latur', 'Dhule', 'Ahmednagar', 'Chandrapur', 'Parbhani', 'Ichalkaranji',
            'Jalna', 'Bhusawal', 'Panvel', 'Satara', 'Beed', 'Yavatmal', 'Kamptee',
            'Gondia', 'Barshi', 'Achalpur', 'Osmanabad', 'Nandurbar', 'Wardha', 'Udgir',
            'Hinganghat', 'Hingoli', 'Washim', 'Buldhana', 'Gadchiroli', 'Ratnagiri',
            'Sindhudurg', 'Alibag', 'Palghar', 'Vasai', 'Virar', 'Bhiwandi', 'Ulhasnagar',
            'Ambarnath', 'Badlapur', 'Karjat', 'Lonavala', 'Talegaon', 'Baramati',
            'Phaltan', 'Karad', 'Islampur', 'Miraj', 'Tasgaon', 'Pandharpur',
            'Shrirampur', 'Kopargaon', 'Sangamner', 'Malegaon', 'Manmad', 'Chalisgaon',
            'Chopda', 'Amalner', 'Pachora', 'Erandol', 'Dharangaon',
        ],
        'Manipur' => [
            'Imphal', 'Thoubal', 'Bishnupur', 'Churachandpur', 'Ukhrul', 'Senapati',
            'Tamenglong', 'Chandel', 'Jiribam', 'Kakching', 'Kangpokpi', 'Noney', 'Pherzawl',
        ],
        'Meghalaya' => [
            'Shillong', 'Tura', 'Jowai', 'Nongpoh', 'Williamnagar', 'Baghmara', 'Resubelpara',
            'Mairang', 'Nongstoin', 'Khliehriat',
        ],
        'Mizoram' => [
            'Aizawl', 'Lunglei', 'Champhai', 'Serchhip', 'Kolasib', 'Lawngtlai', 'Saiha',
            'Mamit', 'Hnahthial', 'Khawzawl', 'Saitual',
        ],
        'Nagaland' => [
            'Kohima', 'Dimapur', 'Mokokchung', 'Tuensang', 'Wokha', 'Zunheboto', 'Mon',
            'Phek', 'Kiphire', 'Longleng', 'Peren', 'Noklak', 'Tseminyu',
        ],
        'Odisha' => [
            'Bhubaneswar', 'Cuttack', 'Rourkela', 'Berhampur', 'Sambalpur', 'Puri', 'Balasore',
            'Bhadrak', 'Baripada', 'Jharsuguda', 'Jeypore', 'Bargarh', 'Rayagada', 'Balangir',
            'Bhawanipatna', 'Kendujhar', 'Paradip', 'Sunabeda', 'Dhenkanal', 'Angul',
            'Jajpur', 'Kendrapara', 'Jagatsinghpur', 'Nayagarh', 'Khordha', 'Ganjam',
            'Gajapati', 'Koraput', 'Malkangiri', 'Nabarangpur', 'Kalahandi', 'Nuapada',
            'Sonepur', 'Boudh', 'Kandhamal', 'Mayurbhanj', 'Sundargarh', 'Deogarh',
        ],
        'Puducherry' => [
            'Puducherry', 'Karaikal', 'Mahe', 'Yanam', 'Oulgaret', 'Villianur',
        ],
        'Punjab' => [
            'Ludhiana', 'Amritsar', 'Jalandhar', 'Patiala', 'Bathinda', 'Mohali', 'Hoshiarpur',
            'Batala', 'Pathankot', 'Moga', 'Abohar', 'Malerkotla', 'Khanna', 'Phagwara',
            'Muktsar', 'Barnala', 'Rajpura', 'Firozpur', 'Kapurthala', 'Sangrur', 'Fazilka',
            'Gurdaspur', 'Kharar', 'Malout', 'Nabha', 'Tarn Taran', 'Jagraon', 'Sunam',
            'Dhuri', 'Nawanshahr', 'Ropar', 'Anandpur Sahib', 'Faridkot', 'Mansa',
            'Zirakpur', 'Dera Bassi', 'Samrala', 'Raikot', 'Doraha',
        ],
        'Rajasthan' => [
            [
                'name' => 'Jaipur',
                'areas' => ['Malviya Nagar', 'Vaishali Nagar', 'Mansarovar', 'C-Scheme', 'Tonk Road', 'Jagatpura'],
            ],
            'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner', 'Alwar', 'Bhilwara', 'Bharatpur',
            'Sikar', 'Pali', 'Sri Ganganagar', 'Kishangarh', 'Beawar', 'Hanumangarh', 'Dausa',
            'Churu', 'Jhunjhunu', 'Tonk', 'Baran', 'Bundi', 'Chittorgarh', 'Nagaur',
            'Banswara', 'Dholpur', 'Jalore', 'Sirohi', 'Barmer', 'Jaisalmer', 'Rajsamand',
            'Pratapgarh', 'Sawai Madhopur', 'Karauli', 'Dungarpur', 'Abu Road', 'Mount Abu',
            'Phalodi', 'Makrana', 'Sujangarh', 'Nokha', 'Bhinmal', 'Sumerpur', 'Sojat',
            'Didwana', 'Ladnu', 'Neem Ka Thana', 'Kotputli', 'Shahpura', 'Chomu',
            'Bassi', 'Phulera', 'Sambhar', 'Jobner',
        ],
        'Sikkim' => [
            'Gangtok', 'Namchi', 'Gyalshing', 'Mangan', 'Rangpo', 'Jorethang', 'Singtam', 'Pakyong',
        ],
        'Tamil Nadu' => [
            [
                'name' => 'Chennai',
                'areas' => ['T Nagar', 'Anna Nagar', 'Velachery', 'OMR', 'Adyar', 'Tambaram', 'Porur', 'Guindy'],
            ],
            'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli', 'Tiruppur',
            'Erode', 'Vellore', 'Thoothukudi', 'Dindigul', 'Thanjavur', 'Ranipet', 'Sivakasi',
            'Karur', 'Udhagamandalam', 'Hosur', 'Nagercoil', 'Kanchipuram', 'Kumarapalayam',
            'Karaikkudi', 'Neyveli', 'Cuddalore', 'Kumbakonam', 'Tiruvannamalai', 'Pollachi',
            'Rajapalayam', 'Gudiyatham', 'Pudukkottai', 'Vaniyambadi', 'Ambur', 'Nagapattinam',
            'Villupuram', 'Tirupathur', 'Ariyalur', 'Perambalur', 'Namakkal', 'Dharmapuri',
            'Krishnagiri', 'Theni', 'Virudhunagar', 'Ramanathapuram', 'Sivaganga', 'Tenkasi',
            'Chengalpattu', 'Tiruvarur', 'Mayiladuthurai', 'Kallakurichi',
        ],
        'Telangana' => [
            [
                'name' => 'Hyderabad',
                'areas' => [
                    'Hitech City', 'Gachibowli', 'Banjara Hills', 'Secunderabad', 'Madhapur',
                    'Kukatpally', 'Miyapur', 'LB Nagar', 'Uppal', 'Kondapur',
                ],
            ],
            'Warangal', 'Nizamabad', 'Khammam', 'Karimnagar', 'Ramagundam', 'Mahbubnagar',
            'Nalgonda', 'Adilabad', 'Suryapet', 'Siddipet', 'Miryalaguda', 'Jagtial',
            'Mancherial', 'Nirmal', 'Kamareddy', 'Medak', 'Sangareddy', 'Vikarabad',
            'Wanaparthy', 'Nagarkurnool', 'Gadwal', 'Narayanpet', 'Jangaon', 'Mahabubabad',
            'Bhadradri Kothagudem', 'Peddapalli', 'Rajanna Sircilla', 'Jayashankar Bhupalpally',
            'Mulugu', 'Narayanpet', 'Medchal', 'Malkajgiri',
        ],
        'Tripura' => [
            'Agartala', 'Udaipur', 'Dharmanagar', 'Kailashahar', 'Belonia', 'Ambassa',
            'Khowai', 'Teliamura', 'Sabroom', 'Sonamura',
        ],
        'Uttar Pradesh' => [
            'Lucknow', 'Kanpur', 'Ghaziabad', 'Agra', 'Varanasi', 'Meerut', 'Prayagraj',
            'Bareilly', 'Aligarh', 'Moradabad', 'Saharanpur', 'Gorakhpur', 'Firozabad',
            'Jhansi', 'Muzaffarnagar', 'Mathura', 'Ayodhya', 'Rampur', 'Shahjahanpur',
            'Farrukhabad', 'Maunath Bhanjan', 'Hapur', 'Etawah', 'Mirzapur', 'Bulandshahr',
            'Sambhal', 'Amroha', 'Hardoi', 'Fatehpur', 'Raebareli', 'Orai', 'Sitapur',
            'Bahraich', 'Modinagar', 'Unnao', 'Jaunpur', 'Lakhimpur', 'Hathras', 'Banda',
            'Pilibhit', 'Barabanki', 'Khurja', 'Gonda', 'Mainpuri', 'Lalitpur', 'Etah',
            'Deoria', 'Azamgarh', 'Ghazipur', 'Sultanpur', 'Ballia', 'Shikohabad', 'Shamli',
            'Budaun', 'Kasganj', 'Basti', 'Ambedkar Nagar', 'Siddharthnagar', 'Maharajganj',
            'Kushinagar', 'Padrauna', 'Chandauli', 'Bhadohi', 'Sonbhadra', 'Robertsganj',
            'Mahoba', 'Hamirpur', 'Chitrakoot', 'Kaushambi', 'Pratapgarh', 'Amethi',
            'Greater Noida',
            [
                'name' => 'Noida',
                'areas' => ['Sector 62', 'Sector 18', 'Sector 137', 'Sector 16', 'Sector 63', 'Sector 135'],
            ],
        ],
        'Uttarakhand' => [
            'Dehradun', 'Haridwar', 'Roorkee', 'Haldwani', 'Rudrapur', 'Kashipur', 'Rishikesh',
            'Nainital', 'Mussoorie', 'Almora', 'Pithoragarh', 'Champawat', 'Bageshwar',
            'Chamoli', 'Gopeshwar', 'Joshimath', 'Uttarkashi', 'Tehri', 'New Tehri',
            'Pauri', 'Kotdwar', 'Srinagar (Garhwal)', 'Ramnagar', 'Sitarganj', 'Khatima',
            'Jaspur', 'Bajpur', 'Gadarpur',
        ],
        'West Bengal' => [
            [
                'name' => 'Kolkata',
                'areas' => [
                    'Salt Lake', 'Park Street', 'Howrah', 'New Town', 'Behala', 'Dum Dum',
                    'Garia', 'Ballygunge', 'Esplanade', 'Rajarhat',
                ],
            ],
            'Siliguri', 'Durgapur', 'Asansol', 'Howrah', 'Bardhaman', 'Malda', 'Baharampur',
            'Habra', 'Kharagpur', 'Shantipur', 'Dankuni', 'Dhulian', 'Ranaghat', 'Haldia',
            'Raiganj', 'Krishnanagar', 'Nabadwip', 'Medinipur', 'Jalpaiguri', 'Balurghat',
            'Bankura', 'Purulia', 'Cooch Behar', 'Alipurduar', 'English Bazar', 'Contai',
            'Tamluk', 'Bishnupur', 'Bolpur', 'Rampurhat', 'Suri', 'Katwa', 'Kalna',
            'Chandannagar', 'Serampore', 'Bhadreswar', 'Rishra', 'Konnagar', 'Uttarpara',
            'Barrackpore', 'Barasat', 'Basirhat', 'Bangaon', 'Diamond Harbour',
        ],
    ];

    $areasMap = locationSeederAreasByStateCity();
    $outStates = [];
    foreach ($states as $stateName => $cities) {
        $outStates[] = [
            'name' => $stateName,
            'cities' => locationSeederNormalizeCities($cities, $areasMap[$stateName] ?? [], (string) $stateName),
        ];
    }

    return [
        'country' => ['name' => 'India', 'code' => 'IN'],
        'states' => $outStates,
    ];
}

function locationSeederFindId(mysqli $conn, string $table, string $name, string $parentCol = '', int $parentId = 0): int
{
    $nameEsc = $conn->real_escape_string($name);
    $sql = "SELECT id FROM `{$table}` WHERE name = '{$nameEsc}' AND status = 'active'";
    if ($parentCol !== '' && $parentId > 0) {
        $sql .= ' AND `' . $parentCol . '` = ' . (int) $parentId;
    }
    $sql .= ' LIMIT 1';
    $res = $conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        return (int) $row['id'];
    }
    return 0;
}

/**
 * Seed Country / State / City / Area.
 *
 * @param array{force?:bool} $opts force=true inserts missing rows even if countries already exist
 * @return array{ok:bool,message:string,counts:array<string,int>}
 */
function seedLocationMasters($conn = null, array $opts = []): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    syncDatabase($conn, false);

    foreach (['master_countries', 'master_states', 'master_cities', 'master_areas'] as $t) {
        if (!dbTableExists($conn, $t)) {
            return [
                'ok' => false,
                'message' => "Missing table: {$t}",
                'counts' => ['countries' => 0, 'states' => 0, 'cities' => 0, 'areas' => 0],
            ];
        }
    }

    $force = !empty($opts['force']);
    $cntRes = $conn->query('SELECT COUNT(*) AS c FROM master_countries');
    $countryCount = $cntRes ? (int) ($cntRes->fetch_assoc()['c'] ?? 0) : 0;
    if (!$force && $countryCount > 0) {
        return [
            'ok' => true,
            'message' => 'Location masters already have data. Skipped (use force to fill missing).',
            'counts' => ['countries' => 0, 'states' => 0, 'cities' => 0, 'areas' => 0],
            'skipped' => true,
        ];
    }

    $data = locationSeederDataset();
    $counts = ['countries' => 0, 'states' => 0, 'cities' => 0, 'areas' => 0];

    $countryName = (string) ($data['country']['name'] ?? 'India');
    $countryCode = (string) ($data['country']['code'] ?? 'IN');
    $countryId = locationSeederFindId($conn, 'master_countries', $countryName);
    if ($countryId <= 0) {
        $hasCurrency = in_array('currency_symbol', dbTableColumns($conn, 'master_countries'), true);
        $currencySql = $hasCurrency ? ", currency_symbol" : '';
        $currencyVal = $hasCurrency ? ", '₹'" : '';
        $ok = $conn->query(
            "INSERT INTO master_countries (name, code{$currencySql}, sort_order, status)
             VALUES (
                '" . $conn->real_escape_string($countryName) . "',
                '" . $conn->real_escape_string($countryCode) . "'{$currencyVal},
                1,
                'active'
             )"
        );
        if (!$ok) {
            return [
                'ok' => false,
                'message' => 'Failed to insert country: ' . $conn->error,
                'counts' => $counts,
            ];
        }
        $countryId = (int) $conn->insert_id;
        $counts['countries']++;
    }

    $stateSort = 0;
    foreach (($data['states'] ?? []) as $stateRow) {
        $stateSort++;
        $stateName = trim((string) ($stateRow['name'] ?? ''));
        if ($stateName === '') {
            continue;
        }
        $stateId = locationSeederFindId($conn, 'master_states', $stateName, 'country_id', $countryId);
        if ($stateId <= 0) {
            $ok = $conn->query(
                "INSERT INTO master_states (country_id, name, sort_order, status)
                 VALUES (
                    " . (int) $countryId . ",
                    '" . $conn->real_escape_string($stateName) . "',
                    " . (int) $stateSort . ",
                    'active'
                 )"
            );
            if (!$ok) {
                continue;
            }
            $stateId = (int) $conn->insert_id;
            $counts['states']++;
        }

        $citySort = 0;
        foreach (($stateRow['cities'] ?? []) as $cityRow) {
            $citySort++;
            $cityName = trim((string) ($cityRow['name'] ?? ''));
            if ($cityName === '') {
                continue;
            }
            $cityId = locationSeederFindId($conn, 'master_cities', $cityName, 'state_id', $stateId);
            if ($cityId <= 0) {
                $ok = $conn->query(
                    "INSERT INTO master_cities (state_id, name, sort_order, status)
                     VALUES (
                        " . (int) $stateId . ",
                        '" . $conn->real_escape_string($cityName) . "',
                        " . (int) $citySort . ",
                        'active'
                     )"
                );
                if (!$ok) {
                    continue;
                }
                $cityId = (int) $conn->insert_id;
                $counts['cities']++;
            }

            // Load existing areas once per city (faster than per-name SELECT)
            $existingAreas = [];
            $arRes = $conn->query(
                'SELECT name FROM master_areas WHERE city_id = ' . (int) $cityId . " AND status = 'active'"
            );
            if ($arRes) {
                while ($ar = $arRes->fetch_assoc()) {
                    $existingAreas[strtolower((string) $ar['name'])] = true;
                }
            }

            $areaSort = 0;
            $batch = [];
            foreach (($cityRow['areas'] ?? []) as $areaName) {
                $areaSort++;
                $areaName = trim((string) $areaName);
                if ($areaName === '') {
                    continue;
                }
                $akey = strtolower($areaName);
                if (isset($existingAreas[$akey])) {
                    continue;
                }
                $existingAreas[$akey] = true;
                $batch[] = '(' . (int) $cityId . ", '" . $conn->real_escape_string($areaName) . "', " . (int) $areaSort . ", 'active')";
                if (count($batch) >= 100) {
                    if ($conn->query(
                        'INSERT INTO master_areas (city_id, name, sort_order, status) VALUES ' . implode(',', $batch)
                    )) {
                        $counts['areas'] += count($batch);
                    }
                    $batch = [];
                }
            }
            if ($batch !== []) {
                if ($conn->query(
                    'INSERT INTO master_areas (city_id, name, sort_order, status) VALUES ' . implode(',', $batch)
                )) {
                    $counts['areas'] += count($batch);
                }
            }
        }
    }

    $total = array_sum($counts);
    return [
        'ok' => true,
        'message' => $total > 0
            ? "Location seed done — countries {$counts['countries']}, states {$counts['states']}, cities {$counts['cities']}, areas {$counts['areas']}."
            : 'Location masters already complete. Nothing new inserted.',
        'counts' => $counts,
    ];
}

/**
 * Called from syncDatabase when with_seed=true.
 */
function ensureLocationMasterDefaults($conn = null): void
{
    seedLocationMasters($conn, ['force' => false]);
}
