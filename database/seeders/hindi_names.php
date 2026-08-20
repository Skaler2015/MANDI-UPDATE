<?php
declare(strict_types=1);

/**
 * Curated Hindi names for states and common commodities (brief §61 — names,
 * never prices).
 *
 * Keys are the folded English name (Str::compareKey), so they match whatever
 * spelling the feed publishes: "Bengal Gram(Gram)(Whole)" and "bengal gram"
 * both fold to the same key where listed. Values are standard Hindi names in
 * everyday market use.
 *
 * This is a starting set, not a claim to completeness:
 *   - Districts and mandis are deliberately absent. There are thousands, their
 *     Hindi spellings vary locally, and a wrong mandi name is as misleading as
 *     a wrong price. Add them from the admin panel (एडमिन → नाम/हिंदी) as you
 *     confirm them.
 *   - Anything not listed here keeps the English name the feed published, which
 *     is always better than a guessed translation.
 *
 * Applied by:  php bin/seed_hindi_names.php
 * Existing values are never overwritten unless --force is passed.
 */

return [
    'states' => [
        'andamanandnicobarislands' => 'अंडमान और निकोबार द्वीपसमूह',
        'andhrapradesh'            => 'आंध्र प्रदेश',
        'arunachalpradesh'         => 'अरुणाचल प्रदेश',
        'assam'                    => 'असम',
        'bihar'                    => 'बिहार',
        'chandigarh'               => 'चंडीगढ़',
        'chattisgarh'              => 'छत्तीसगढ़',
        'chhattisgarh'             => 'छत्तीसगढ़',
        'dadraandnagarhaveli'      => 'दादरा और नगर हवेली',
        'damananddiu'              => 'दमन और दीव',
        'delhi'                    => 'दिल्ली',
        'nctofdelhi'               => 'दिल्ली',
        'goa'                      => 'गोवा',
        'gujarat'                  => 'गुजरात',
        'haryana'                  => 'हरियाणा',
        'himachalpradesh'          => 'हिमाचल प्रदेश',
        'jammuandkashmir'          => 'जम्मू और कश्मीर',
        'jharkhand'                => 'झारखंड',
        'karnataka'                => 'कर्नाटक',
        'kerala'                   => 'केरल',
        'ladakh'                   => 'लद्दाख',
        'lakshadweep'              => 'लक्षद्वीप',
        'madhyapradesh'            => 'मध्य प्रदेश',
        'maharashtra'              => 'महाराष्ट्र',
        'manipur'                  => 'मणिपुर',
        'meghalaya'                => 'मेघालय',
        'mizoram'                  => 'मिज़ोरम',
        'nagaland'                 => 'नागालैंड',
        'odisha'                   => 'ओडिशा',
        'orissa'                   => 'ओडिशा',
        'puducherry'               => 'पुदुचेरी',
        'pondicherry'              => 'पुदुचेरी',
        'punjab'                   => 'पंजाब',
        'rajasthan'                => 'राजस्थान',
        'sikkim'                   => 'सिक्किम',
        'tamilnadu'                => 'तमिलनाडु',
        'telangana'                => 'तेलंगाना',
        'tripura'                  => 'त्रिपुरा',
        'uttarakhand'              => 'उत्तराखंड',
        'uttrakhand'               => 'उत्तराखंड',
        'uttarpradesh'             => 'उत्तर प्रदेश',
        'westbengal'               => 'पश्चिम बंगाल',
    ],

    'commodities' => [
        // Cereals and millets
        'wheat'            => 'गेहूँ',
        'paddydhan'        => 'धान',
        'paddydhancommon'  => 'धान',
        'paddy'            => 'धान',
        'rice'             => 'चावल',
        'maize'            => 'मक्का',
        'bajra'            => 'बाजरा',
        'bajrapearlmilletcumbu' => 'बाजरा',
        'jowar'            => 'ज्वार',
        'jowarsorghum'     => 'ज्वार',
        'barley'           => 'जौ',
        'barleyjau'        => 'जौ',
        'ragi'             => 'रागी',
        'ragifingermillet'  => 'रागी',

        // Pulses
        'gram'             => 'चना',
        'bengalgram'       => 'चना',
        'bengalgramgramwhole' => 'चना',
        'bengalgramdalchanadal' => 'चना दाल',
        'arhar'            => 'अरहर',
        'arhurtur'         => 'अरहर',
        'arhardaltur'      => 'अरहर दाल',
        'greengrammoongwhole' => 'मूंग',
        'moong'            => 'मूंग',
        'blackgramurdbeans' => 'उड़द',
        'urd'              => 'उड़द',
        'lentilmasurwhole' => 'मसूर',
        'masur'            => 'मसूर',
        'peasdrywhole'     => 'सूखा मटर',
        'kabulichana'      => 'काबुली चना',
        'kulthihorsegram'  => 'कुलथी',
        'cowpealobiakaranti' => 'लोबिया',

        // Oilseeds
        'mustard'          => 'सरसों',
        'mustardoil'       => 'सरसों तेल',
        'groundnut'        => 'मूंगफली',
        'groundnutseed'    => 'मूंगफली',
        'soyabean'         => 'सोयाबीन',
        'soybean'          => 'सोयाबीन',
        'sesamum'          => 'तिल',
        'sesamumsesamgingelly' => 'तिल',
        'castorseed'       => 'अरंडी',
        'sunflower'        => 'सूरजमुखी',
        'linseed'          => 'अलसी',
        'nigerseed'        => 'रामतिल',
        'safflower'        => 'कुसुम',
        'copra'            => 'खोपरा',

        // Commercial crops
        'cotton'           => 'कपास',
        'kapas'            => 'कपास',
        'guarseedcluster beans seed' => 'ग्वार',
        'guarseed'         => 'ग्वार',
        'guar'             => 'ग्वार',
        'clusterbeans'     => 'ग्वार फली',
        'sugarcane'        => 'गन्ना',
        'jaggerygur'       => 'गुड़',
        'jute'             => 'जूट',
        'isabgol'          => 'इसबगोल',
        'arecanutbetelnut' => 'सुपारी',
        'coconut'          => 'नारियल',
        'cashewnuts'       => 'काजू',

        // Spices
        'chilliredcapsicum' => 'लाल मिर्च',
        'dryredchilli'     => 'लाल मिर्च',
        'greenchilli'      => 'हरी मिर्च',
        'turmeric'         => 'हल्दी',
        'coriander'        => 'धनिया',
        'corianderseed'    => 'धनिया बीज',
        'cumin'            => 'जीरा',
        'cuminseedjeera'   => 'जीरा',
        'fennelseedsaunf'  => 'सौंफ',
        'fenugreekseed'    => 'मेथी दाना',
        'methiseeds'       => 'मेथी दाना',
        'ajwan'            => 'अजवाइन',
        'garlic'           => 'लहसुन',
        'ginger'           => 'अदरक',
        'gingerdry'        => 'सोंठ',
        'blackpepper'      => 'काली मिर्च',
        'cardamoms'        => 'इलायची',
        'tamarindfruit'    => 'इमली',

        // Vegetables
        'onion'            => 'प्याज',
        'potato'           => 'आलू',
        'tomato'           => 'टमाटर',
        'brinjal'          => 'बैंगन',
        'cauliflower'      => 'फूलगोभी',
        'cabbage'          => 'पत्तागोभी',
        'bhindiladiesfinger' => 'भिंडी',
        'bottlegourd'      => 'लौकी',
        'bittergourd'      => 'करेला',
        'ridgeguardtori'   => 'तोरई',
        'pumpkin'          => 'कद्दू',
        'cucumbarkheera'   => 'खीरा',
        'carrot'           => 'गाजर',
        'radish'           => 'मूली',
        'beetroot'         => 'चुकंदर',
        'peaswetpodded'    => 'हरी मटर',
        'greenpeas'        => 'हरी मटर',
        'capsicum'         => 'शिमला मिर्च',
        'spinach'          => 'पालक',
        'methileaves'      => 'मेथी',
        'coriandercoriandarleaves' => 'हरा धनिया',
        'mint'             => 'पुदीना',
        'colacasia'        => 'अरबी',
        'sweetpotato'      => 'शकरकंद',
        'drumstick'        => 'सहजन',
        'beans'            => 'सेम',
        'frenchbeansfrasbean' => 'फ्रेंच बीन्स',
        'elephantyamsuran' => 'जिमीकंद',
        'raw mango'        => 'कच्चा आम',

        // Fruits
        'banana'           => 'केला',
        'mango'            => 'आम',
        'apple'            => 'सेब',
        'grapes'           => 'अंगूर',
        'orange'           => 'संतरा',
        'kinnow'           => 'किन्नू',
        'mousambisweetlime' => 'मौसंबी',
        'lemon'            => 'नींबू',
        'papaya'           => 'पपीता',
        'guava'            => 'अमरूद',
        'pomegranate'      => 'अनार',
        'watermelon'       => 'तरबूज',
        'karbujmusk melon' => 'खरबूजा',
        'pineapple'        => 'अनानास',
        'litchi'           => 'लीची',
        'pear'             => 'नाशपाती',
        'amlanellikai'     => 'आँवला',
        'jackfruit'        => 'कटहल',
    ],
];
