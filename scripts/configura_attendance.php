<?php
// configura_attendance.php: configura el connector Attendance (mod_attendance).
//
// Ús (al servidor, com a www-data):
//   sudo -u www-data php configura_attendance.php [--curs=PROVA] [--professor=profe1]
//                                                 [--activitat="Assistència"] [--sessio-ara]
//
// Fa, i es pot tornar a executar sense duplicar res:
//   1. Paràmetres del lloc (Administració del lloc → Connectors → Mòduls d'activitat → Attendance).
//   2. Estats per defecte (per a les activitats noves) i estats de les activitats del curs, en català.
//   3. Avís d'absències per defecte i a cada activitat del curs.
//   4. Activitats del curs: nota sobre 10 i 10 sessions setmanals (dilluns de 9 a 11)
//      del 11/01/2027 al 15/03/2027, amb automarcatge per part de l'alumnat.
//   5. Amb --sessio-ara, una sessió nova oberta ara mateix (1 hora) per provar l'automarcatge
//      (aquesta sí que se'n crea una de nova cada vegada).
// Sense --activitat es configuren totes les activitats Attendance del curs.

define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/attendance/lib.php');
require_once($CFG->dirroot . '/mod/attendance/locallib.php');

[$opts] = cli_get_params(
    ['curs' => 'PROVA', 'professor' => 'profe1', 'activitat' => '', 'sessio-ara' => false, 'help' => false],
    ['h' => 'help']
);
// Moodle desa la descripció de les sessions com a fitxers de l'usuari actual: cal un usuari.
\core\session\manager::set_user(get_admin());

if ($opts['help']) {
    echo "Ús: php configura_attendance.php [--curs=PROVA] [--professor=profe1] [--activitat=NOM] [--sessio-ara]\n";
    exit(0);
}

$assumpte = "Avís d'assistència";
// Moodle substitueix %warningpercent% i %percent% per un número sense el símbol %: per això «%%».
$missatge = "Hola %userfirstname%,\n\n"
    . "La teva assistència a %coursename% (%attendancename%) ha baixat per sota del %warningpercent%% "
    . "i ara és del %percent%%.\n\n"
    . "Recorda que per mantenir l'avaluació contínua has d'assistir com a mínim al 80% de les classes. "
    . "Si tens algun problema, parla amb el teu professor o tutor.\n\n"
    . "Campus virtual Institut Turó Blau";

// 1. Paràmetres del lloc.
$config = [
    'enablewarnings' => 1,          // activa els avisos d'absències
    'warningpercent' => 80,         // avisa per sota del 80% d'assistència
    'warnafter' => 4,               // només quan ja s'han passat 4 sessions
    'maxwarn' => 1,                 // un sol avís per alumne
    'emailuser' => 1,               // l'avís arriba a l'alumne
    'emailsubject' => $assumpte,
    'emailcontent' => $missatge,
    'studentscanmark_default' => 1, // les sessions noves deixen que l'alumnat marqui la seva assistència
    'automark_default' => ATTENDANCE_AUTOMARK_CLOSE, // en tancar la sessió, qui no s'ha marcat queda «Absent»
    'preventsharedip' => ATTENDANCE_SHAREDIP_DISABLED, // a l'institut tothom surt per la mateixa IP pública
];
foreach ($config as $nom => $valor) {
    set_config($nom, $valor, 'attendance');
}
echo "Paràmetres del lloc: fets\n";

// 2. Estats en català. La clau és l'acrònim original en anglès (o el nou, si ja s'havia executat).
//    studentavailability: minuts des de l'inici de la sessió en què l'alumne pot triar l'estat
//    (null = tota la sessió, '0' = l'alumne no el pot triar).
$estats = [
    'P' => ['acronym' => 'P', 'description' => 'Present', 'grade' => 2, 'studentavailability' => 15, 'setunmarked' => 0],
    'L' => ['acronym' => 'R', 'description' => 'Retard', 'grade' => 1, 'studentavailability' => 60, 'setunmarked' => 0],
    'E' => ['acronym' => 'J', 'description' => 'Justificada', 'grade' => 1, 'studentavailability' => '0', 'setunmarked' => 0],
    'A' => ['acronym' => 'A', 'description' => 'Absent', 'grade' => 0, 'studentavailability' => '0', 'setunmarked' => 1],
];
$nouacronim = ['P' => 'P', 'L' => 'R', 'E' => 'J', 'A' => 'A'];

function configura_estats(int $attendanceid, array $estats, array $nouacronim): void {
    global $DB;
    foreach ($estats as $original => $dades) {
        // Primer l'acrònim original (L, E...) i, si ja no hi és, el nou (R, J...):
        // així no es confon amb un estat propi que ja es digués R o J.
        $estat = false;
        foreach (array_unique([$original, $nouacronim[$original]]) as $acronim) {
            $trobats = $DB->get_records('attendance_statuses',
                ['attendanceid' => $attendanceid, 'setnumber' => 0, 'deleted' => 0, 'acronym' => $acronim], 'id', '*', 0, 1);
            if ($trobats) {
                $estat = reset($trobats);
                break;
            }
        }
        if (!$estat) {
            echo "  (no hi ha l'estat {$original} a l'activitat {$attendanceid})\n";
            continue;
        }
        foreach ($dades as $camp => $valor) {
            $estat->$camp = $valor;
        }
        $DB->update_record('attendance_statuses', $estat);
    }
}
configura_estats(0, $estats, $nouacronim);
echo "Estats per defecte: fets\n";

// 3. Avís d'absències (idnumber 0 = valor per defecte de les activitats noves).
function configura_avis(int $idnumber, string $assumpte, string $missatge, string $tercers): void {
    global $DB;
    $avis = $DB->get_record('attendance_warning', ['idnumber' => $idnumber, 'warningpercent' => 80, 'warnafter' => 4]);
    $dades = (object) [
        'idnumber' => $idnumber, 'warningpercent' => 80, 'warnafter' => 4, 'maxwarn' => 1,
        'emailuser' => 1, 'emailsubject' => $assumpte, 'emailcontent' => $missatge,
        'emailcontentformat' => FORMAT_PLAIN, 'thirdpartyemails' => $tercers,
    ];
    if ($avis) {
        $dades->id = $avis->id;
        // Es conserven els altres destinataris que el professor hagi afegit des de Moodle.
        $llista = array_filter(array_merge(explode(',', (string) $avis->thirdpartyemails), explode(',', $tercers)));
        $dades->thirdpartyemails = implode(',', array_unique($llista));
        $DB->update_record('attendance_warning', $dades);
    } else {
        $DB->insert_record('attendance_warning', $dades);
    }
}
configura_avis(0, $assumpte, $missatge, '');
echo "Avís per defecte: fet\n";

// 4. Activitats Attendance del curs.
$curs = $DB->get_record('course', ['shortname' => $opts['curs']], '*', MUST_EXIST);
$professor = $DB->get_record('user', ['username' => $opts['professor'], 'deleted' => 0], 'id', MUST_EXIST);
$zona = new DateTimeZone('Europe/Madrid');

$filtre = ['course' => $curs->id];
if ($opts['activitat'] !== '') {
    $filtre['name'] = $opts['activitat'];
}
$activitats = $DB->get_records('attendance', $filtre);
if (!$activitats) {
    cli_error("No hi ha cap activitat Attendance al curs {$opts['curs']}" .
        ($opts['activitat'] !== '' ? " amb el nom «{$opts['activitat']}»" : ''));
}
foreach ($activitats as $att) {
    $cm = get_coursemodule_from_instance('attendance', $att->id, $curs->id, false, MUST_EXIST);
    echo "Activitat «{$att->name}» (id {$att->id}):\n";

    configura_estats($att->id, $estats, $nouacronim);
    echo "  estats en català\n";

    // El professor també rep l'avís (thirdpartyemails és una llista d'id d'usuari).
    configura_avis($att->id, $assumpte, $missatge, (string) $professor->id);
    echo "  avís d'absències: per sota del 80% després de 4 sessions, a l'alumne i al professor\n";

    if ((int) $att->grade !== 10) {
        $att->grade = 10;
        $att->timemodified = time();
        $DB->update_record('attendance', $att);
    }
    // Sempre: l'element del llibre de qualificacions i les notes han de quedar sobre 10.
    // Amb una còpia: aquestes funcions hi afegeixen camps que mod_attendance_structure no accepta.
    $perqualificar = clone $att;
    $perqualificar->cmidnumber = $cm->idnumber;
    attendance_grade_item_update($perqualificar);
    attendance_update_users_grade(clone $att);
    echo "  nota sobre 10\n";

    $structure = new mod_attendance_structure($att, $cm, $curs, context_module::instance($cm->id));
    $sessions = [];
    $dia = new DateTime('2027-01-11 09:00', $zona);   // dilluns
    for ($i = 0; $i < 10; $i++) {
        $sessions[] = ['inici' => $dia->getTimestamp(), 'durada' => 2 * HOURSECS,
            'descripcio' => 'Classe setmanal ' . ($i + 1)];
        $dia->modify('+1 week');
    }
    if ($opts['sessio-ara']) {
        $sessions[] = ['inici' => time() - 5 * MINSECS, 'durada' => HOURSECS,
            'descripcio' => "Sessió de prova de l'automarcatge"];
    }
    $noves = 0;
    foreach ($sessions as $s) {
        // Es compara per data i hora d'inici: la descripció és un camp de text i Moodle
        // no permet fer-la servir en una condició (amb la depuració activada dona error).
        if ($DB->record_exists('attendance_sessions', ['attendanceid' => $att->id, 'sessdate' => $s['inici']])) {
            continue;
        }
        $structure->add_session((object) [
            'sessdate' => $s['inici'], 'duration' => $s['durada'], 'groupid' => 0,
            'description' => $s['descripcio'], 'descriptionformat' => FORMAT_HTML, 'descriptionitemid' => 0,
            'timemodified' => time(), 'statusset' => 0, 'calendarevent' => 1,
            'studentscanmark' => 1, 'allowupdatestatus' => 0, 'studentsearlyopentime' => 0,
            'autoassignstatus' => 0, 'studentpassword' => '', 'subnet' => '',
            'automark' => ATTENDANCE_AUTOMARK_CLOSE, 'absenteereport' => 1,
            'preventsharedip' => ATTENDANCE_SHAREDIP_DISABLED, 'preventsharediptime' => 0,
            'includeqrcode' => 0, 'rotateqrcode' => 0, 'rotateqrcodesecret' => '',
        ]);
        $noves++;
    }
    echo "  sessions noves: {$noves}\n";
}
echo "Fet.\n";
