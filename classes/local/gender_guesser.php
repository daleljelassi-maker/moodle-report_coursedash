<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Estimates girl / boy from a first name, for aggregated statistics only.
 *
 * Covers common Arabic first names written in Latin letters (French and English
 * spellings) and in Arabic script, plus frequent French first names.
 * Names used for both girls and boys (Nour, Wissam, Jihad, Rayan, Alaa…) are
 * deliberately absent: they stay "undetermined" rather than being guessed.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Gender estimation.
 */
class gender_guesser {

    /** Girl. */
    const GIRL = 'f';
    /** Boy. */
    const BOY = 'm';

    /** @var string[] built-in girl names (normalised on load) */
    const GIRLS = [
        // Arabic names, Latin spellings.
        'aicha', 'aisha', 'aya', 'ahlam', 'amal', 'amel', 'amina', 'aminata', 'anissa', 'asma', 'asmaa',
        'assia', 'basma', 'bouchra', 'bochra', 'chahrazed', 'chaima', 'chaimaa', 'shaima', 'chourouk',
        'dalila', 'djamila', 'jamila', 'djihane', 'jihane', 'dounia', 'donia', 'douaa', 'doua', 'fadwa',
        'fairouz', 'farah', 'fatima', 'fatma', 'fatiha', 'fatna', 'fatimazahra', 'feriel', 'firdaous',
        'ghada', 'ghita', 'ghizlane', 'ghizlaine', 'habiba', 'hafsa', 'hajar', 'hadjer', 'halima', 'hamida',
        'hana', 'hanane', 'hanan', 'hasna', 'hasnaa', 'hayat', 'hayet', 'hiba', 'hind', 'houda', 'huda',
        'ibtissam', 'ibtissem', 'ihsane', 'ikram', 'ilham', 'ilhem', 'imane', 'imene', 'iman', 'ines',
        'insaf', 'jana', 'jannat', 'kahina', 'karima', 'kawtar', 'kaoutar', 'kaouthar', 'kawthar', 'kenza',
        'khadija', 'khadidja', 'lamia', 'lamiae', 'lamis', 'latifa', 'leila', 'leyla', 'layla', 'lilia',
        'lina', 'lyna', 'loubna', 'lujain', 'loujain', 'lydia', 'maissa', 'mayssa', 'malak', 'malika',
        'manel', 'manal', 'maram', 'maria', 'mariam', 'maryam', 'meriem', 'meryem', 'myriam', 'meriam',
        'maroua', 'marwa', 'melissa', 'mouna', 'mona', 'mounia', 'nabila', 'nada', 'nadia', 'nadjet',
        'naima', 'najat', 'narimane', 'nassima', 'nawal', 'naoual', 'nesma', 'nesrine', 'nisrine', 'nihal',
        'nora', 'nouha', 'oumaima', 'oumayma', 'umaima', 'ouarda', 'radia', 'rabia', 'rahma', 'raja',
        'rajae', 'rachida', 'rania', 'ranim', 'rawan', 'razika', 'riham', 'rihab', 'rim', 'reem', 'rokia',
        'roukaya', 'ruqaya', 'sabrina', 'safae', 'safaa', 'safa', 'saida', 'sakina', 'salima', 'salma',
        'selma', 'samar', 'samia', 'samira', 'sana', 'sanaa', 'sara', 'sarah', 'sawsan', 'saoussen',
        'selsabil', 'shahd', 'siham', 'sihem', 'sirine', 'syrine', 'sonia', 'souad', 'souhila', 'soumia',
        'soumaya', 'sumaya', 'tasnim', 'tesnim', 'tasneem', 'wafa', 'wahiba', 'wassila', 'widad', 'wiam',
        'wissal', 'yamina', 'yara', 'yasmine', 'yasmina', 'yousra', 'yusra', 'youssra', 'zahra', 'zohra',
        'zakia', 'zeina', 'zina', 'zineb', 'zaineb', 'zeineb', 'zainab', 'zoubida', 'chifa', 'lamya',
        // Frequent French first names.
        'alice', 'anais', 'anne', 'audrey', 'aurelie', 'camelia', 'carla', 'caroline', 'catherine',
        'celine', 'chloe', 'christine', 'clara', 'claire', 'elise', 'elodie', 'emilie', 'emma', 'eva',
        'helene', 'isabelle', 'jade', 'julie', 'juliette', 'laura', 'lea', 'louise', 'lucie', 'manon',
        'marie', 'mathilde', 'nathalie', 'oceane', 'pauline', 'sophie', 'valerie', 'zoe',
        // Arabic script.
        'مريم', 'زينب', 'اسماء', 'هاجر', 'شيماء', 'ايمان', 'سلمى', 'ليلى', 'ياسمين', 'نسرين', 'حنان',
        'هدى', 'دنيا', 'اكرام', 'الهام', 'ابتسام', 'سناء', 'صفاء', 'وفاء', 'رانيا', 'لمياء', 'منال',
        'مروى', 'منى', 'نوال', 'ريم', 'سهام', 'سعاد', 'يسرى', 'زهراء', 'امل', 'رحاب', 'لينا', 'ملاك',
        'مرام', 'رنا', 'جنى', 'يارا', 'هند', 'كوثر', 'غزلان', 'بشرى', 'دعاء', 'لبنى', 'ايناس', 'هيفاء',
        'نهى', 'شهد', 'سوسن', 'سارة', 'فاطمة', 'عائشة', 'خديجة',
    ];

    /** @var string[] built-in boy names (normalised on load) */
    const BOYS = [
        // Arabic names, Latin spellings.
        'achraf', 'ashraf', 'adam', 'adel', 'adil', 'adnane', 'adnan', 'ahmed', 'ahmad', 'aimen', 'aymen',
        'ayman', 'aymane', 'aissa', 'issa', 'akram', 'ali', 'amine', 'amin', 'amir', 'amjad', 'ammar',
        'anas', 'anass', 'anis', 'anouar', 'anwar', 'aziz', 'ayoub', 'ayyoub', 'bachir', 'bashir', 'badr',
        'badre', 'baha', 'bassam', 'bassem', 'bilal', 'brahim', 'ibrahim', 'chafik', 'chakib', 'chaker',
        'cherif', 'sharif', 'dhia', 'djalal', 'jalal', 'djamel', 'jamal', 'jamel', 'driss', 'idriss',
        'idris', 'elias', 'ilyes', 'ilyas', 'ilias', 'ilyass', 'fadi', 'fahd', 'fares', 'farid', 'faouzi',
        'fawzi', 'faycal', 'faisal', 'fouad', 'ghani', 'ghassan', 'habib', 'hakim', 'hamdi', 'hamid',
        'hamza', 'hani', 'haroun', 'harun', 'hassan', 'hasan', 'hatem', 'haytham', 'haitham', 'hicham',
        'hichem', 'hisham', 'hocine', 'houcine', 'hossam', 'houssem', 'hussein', 'houssein', 'idir',
        'imad', 'imed', 'imran', 'ismail', 'ismael', 'smail', 'issam', 'jaber', 'jawad', 'jamil', 'kacem',
        'qasim', 'kamal', 'kamel', 'karam', 'karim', 'kareem', 'khalid', 'khaled', 'khalil', 'lahcen',
        'lakhdar', 'larbi', 'lotfi', 'mahdi', 'mehdi', 'maher', 'majed', 'majid', 'malek', 'malik',
        'marwane', 'marouane', 'marwan', 'mazen', 'moez', 'mohamed', 'mohammed', 'muhammad', 'mohamad',
        'mohammad', 'mohsen', 'mokhtar', 'montassar', 'mouad', 'mouadh', 'moad', 'mounir', 'monir',
        'mourad', 'murad', 'moussa', 'musa', 'mustapha', 'mustafa', 'moustafa', 'mostafa', 'muhannad',
        'nabil', 'nader', 'nadir', 'naim', 'najib', 'nacer', 'nasser', 'nassim', 'nasreddine', 'nazim',
        'nidal', 'nidhal', 'nizar', 'nordine', 'noureddine', 'nourdine', 'nourredine', 'omar', 'umar',
        'othmane', 'othman', 'osman', 'oualid', 'walid', 'oussama', 'ousama', 'osama', 'ossama', 'rabah',
        'rabie', 'rabii', 'rachid', 'rashid', 'raed', 'rafik', 'rami', 'reda', 'rida', 'ridha', 'redouane',
        'ridouane', 'ridwan', 'riad', 'riyad', 'saad', 'saber', 'sabri', 'sadek', 'sadok', 'safouane',
        'safwan', 'said', 'salah', 'salem', 'salim', 'sami', 'samir', 'seddik', 'sedik', 'seif',
        'sifeddine', 'slimane', 'soulaimane', 'souleymane', 'sulaiman', 'sulayman', 'sofiane', 'sofian',
        'soufiane', 'souhail', 'suhail', 'taha', 'tahar', 'tamer', 'taoufik', 'tawfik', 'toufik', 'tarek',
        'tariq', 'tayeb', 'thamer', 'wael', 'wajdi', 'wassim', 'yacine', 'yassine', 'yasine', 'yassin',
        'yahya', 'yahia', 'yanis', 'yasser', 'yassir', 'yazid', 'younes', 'youness', 'yunus', 'youssef',
        'yousef', 'youcef', 'yusuf', 'zakaria', 'zakariya', 'zakarya', 'zaki', 'ziad', 'ziyad', 'zied',
        'zine', 'zinedine', 'zineddine', 'zoubir', 'zouhair', 'zohair',
        // Frequent French first names.
        'alexandre', 'antoine', 'arthur', 'benjamin', 'clement', 'david', 'enzo', 'eric', 'etienne',
        'florian', 'francois', 'guillaume', 'hugo', 'jean', 'jerome', 'julien', 'kevin', 'louis', 'lucas',
        'mathieu', 'maxime', 'nicolas', 'olivier', 'paul', 'pierre', 'quentin', 'romain', 'sebastien',
        'theo', 'thomas', 'vincent',
        // Arabic script.
        'محمد', 'احمد', 'علي', 'عمر', 'يوسف', 'ابراهيم', 'اسماعيل', 'حسن', 'حسين', 'كريم', 'خالد', 'رشيد',
        'سعيد', 'سعد', 'صالح', 'سليم', 'سمير', 'سفيان', 'طارق', 'وليد', 'ياسين', 'يحيى', 'زكرياء', 'زكريا',
        'ادم', 'امين', 'انس', 'ايوب', 'ايمن', 'بلال', 'عادل', 'عزيز', 'بدر', 'بشير', 'جمال', 'جلال',
        'ادريس', 'الياس', 'فارس', 'فؤاد', 'فريد', 'فيصل', 'هشام', 'حميد', 'عماد', 'عصام', 'جواد', 'كمال',
        'خليل', 'مراد', 'منير', 'مصطفى', 'نبيل', 'نادر', 'ناصر', 'نسيم', 'رضا', 'رياض', 'سامي', 'سليمان',
        'طه', 'وسيم', 'وائل', 'يونس', 'عيسى', 'موسى', 'هارون', 'مهدي', 'مختار', 'معاذ', 'نزار', 'صابر',
        'ياسر', 'زياد', 'امير', 'انور', 'اشرف', 'اكرم', 'عدنان', 'عمار', 'مالك', 'مروان', 'ماهر', 'ماجد',
        'رامي', 'هاني', 'حاتم', 'هيثم', 'حمزة', 'اسامة',
    ];

    /** @var string[] Arabic names ending with "ة" that are boys' names */
    const BOYS_TAMARBUTA = ['حمزة', 'اسامة', 'طلحة', 'عبيدة', 'معاوية', 'عروة', 'حذيفة', 'عكرمة', 'قتادة'];

    /** @var array normalised name => GIRL|BOY */
    protected $dictionary = [];

    /**
     * Constructor.
     *
     * @param string $extragirls extra girl names (comma or line separated), from the settings
     * @param string $extraboys extra boy names, from the settings
     */
    public function __construct(string $extragirls = '', string $extraboys = '') {
        foreach (self::GIRLS as $name) {
            $this->dictionary[self::normalise($name)] = self::GIRL;
        }
        foreach (self::BOYS as $name) {
            $this->dictionary[self::normalise($name)] = self::BOY;
        }
        // Names added by the administrator win over the built-in lists.
        foreach (self::split_list($extragirls) as $name) {
            $this->dictionary[$name] = self::GIRL;
        }
        foreach (self::split_list($extraboys) as $name) {
            $this->dictionary[$name] = self::BOY;
        }
    }

    /**
     * Estimates the gender from a first name.
     *
     * @param string $firstname
     * @return string|null GIRL, BOY or null when undetermined
     */
    public function guess(string $firstname): ?string {
        $full = self::normalise($firstname);
        if ($full === '') {
            return null;
        }
        // Whole first name first (e.g. "Fatima Zahra" => "fatimazahra" is not split).
        $joined = str_replace(' ', '', $full);
        if (isset($this->dictionary[$joined])) {
            return $this->dictionary[$joined];
        }
        $token = explode(' ', $full)[0];
        if (isset($this->dictionary[$token])) {
            return $this->dictionary[$token];
        }
        // "Abd…" (Abdelkader, Abderrahmane, Abdou…) and "Abou / Abu…" are boys' names.
        if (preg_match('/^(abd|abou|abu)/', $token) || preg_match('/^(عبد|ابو)/u', $token)) {
            return self::BOY;
        }
        // Arabic script: ending with "ة" is a girl's name, except a few known boys' names.
        if (preg_match('/ة$/u', $token)) {
            return in_array($token, array_map([self::class, 'normalise'], self::BOYS_TAMARBUTA), true)
                ? self::BOY : self::GIRL;
        }
        return null;
    }

    /**
     * Interprets a value stored in a profile field ("Fille", "F", "Garçon", "Male", "أنثى"…).
     *
     * @param string $value
     * @return string|null
     */
    public static function from_profile_value(string $value): ?string {
        $v = self::normalise(strip_tags($value));
        if ($v === '') {
            return null;
        }
        $girls = ['f', 'fille', 'femme', 'feminin', 'female', 'girl', 'woman', 'mme', 'madame', 'انثى', 'بنت', 'فتاة'];
        $boys  = ['m', 'h', 'garcon', 'homme', 'masculin', 'male', 'boy', 'man', 'm.', 'monsieur', 'ذكر', 'ولد'];
        $girls = array_map([self::class, 'normalise'], $girls);
        $boys  = array_map([self::class, 'normalise'], $boys);
        if (in_array($v, $girls, true)) {
            return self::GIRL;
        }
        if (in_array($v, $boys, true)) {
            return self::BOY;
        }
        return null;
    }

    /**
     * Lower case, no accents, no Arabic diacritics, unified alef / ya, single spaces.
     *
     * @param string $name
     * @return string
     */
    public static function normalise(string $name): string {
        $name = trim(\core_text::strtolower($name));
        if (!preg_match('/\p{Arabic}/u', $name)) {
            // Latin script only: "Inès" => "ines", "Fayçal" => "faycal".
            $name = \core_text::specialtoascii($name);
        }
        // Arabic: remove diacritics and tatweel, unify alef and final ya.
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name);
        $name = str_replace(['أ', 'إ', 'آ', 'ٱ', 'ى'], ['ا', 'ا', 'ا', 'ا', 'ي'], $name);
        $name = str_replace(['-', '_', '.', "'", '’'], ' ', $name);
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Splits a list typed in the settings.
     *
     * @param string $list
     * @return string[]
     */
    protected static function split_list(string $list): array {
        $names = preg_split('/[\s,;]+/u', $list, -1, PREG_SPLIT_NO_EMPTY);
        return array_filter(array_map([self::class, 'normalise'], $names));
    }
}
