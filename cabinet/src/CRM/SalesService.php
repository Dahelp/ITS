<?php
declare(strict_types=1);

namespace ITS\CRM;

use DomainException;
use ITS\Core\{Store,Access};

final class SalesService
{
    public const STAGES = ['need'=>'Потребность уточнена','selection'=>'Подбор','offer'=>'КП',
        'approval'=>'Согласование','won'=>'Выиграно','lost'=>'Проиграно'];
    public const NEXT = ['need'=>'selection','selection'=>'offer','offer'=>'approval','approval'=>'won'];

    public function __construct(private Store $db, private int $actor) {}

    public static function install(Store $db): void
    {
        $db->db->exec('CREATE TABLE IF NOT EXISTS profile_versions (
            client_id TEXT PRIMARY KEY REFERENCES clients(id), version INTEGER NOT NULL, actor INTEGER, updated INTEGER)');
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='deals'")->fetchColumn()) {
            $db->atomic(fn()=>$db->db->exec(file_get_contents(__DIR__.'/../../database/Sales.sql')));
        }
    }

    private function visible(string $id): array
    {
        $card = (new QualificationService($this->db))->card($this->actor,$id);
        (new Access($this->db))->requireScope($this->actor,$card,'write');
        return $card;
    }

    public function list(array $filter=[]): array
    {
        $rows = $this->db->query("SELECT l.number,l.team,l.client_id,l.status,l.need,l.version AS lead_version,
            c.kind,c.owner,k.name,p.kind AS profile,p.details,p.consent,coalesce(pv.version,0) AS profile_version,d.id,d.amount,d.stage,d.reason,
            d.version,d.probability,d.basis,d.subject,d.expected,d.competitors
            FROM leads l JOIN contexts c ON c.id=l.number AND c.team=l.team AND c.kind='lead'
            JOIN clients k ON k.id=l.client_id AND k.team=l.team LEFT JOIN client_profiles p ON p.client_id=k.id
            LEFT JOIN profile_versions pv ON pv.client_id=k.id LEFT JOIN deals d ON d.lead=l.number ORDER BY l.created DESC,l.number")->fetchAll();
        $access = new Access($this->db);
        $visible = $counts = [];
        foreach ($rows as $row) {
            try {
                $access->requireScope($this->actor,$row,'read');
            } catch (DomainException) {
                continue;
            }
            if (!empty($filter['client']) && $row['client_id']!==$filter['client']) continue;
            if (!empty($filter['manager']) && $row['owner']!==(int)$filter['manager']) continue;
            if (!empty($filter['stage']) && $row['stage']!==$filter['stage']) continue;
            if (!empty($filter['q']) && mb_stripos($row['name'].' '.$row['subject'],trim($filter['q']))===false) continue;
            try {
                $access->requireScope($this->actor,$row,'team');
            } catch (DomainException) {
                $row['details'] = $row['consent'] = null;
            }
            $row['contacts'] = [];
            foreach ($this->db->query('SELECT kind,normalized FROM contacts WHERE team=? AND client_id=?',
                [$row['team'],$row['client_id']]) as $contact) {
                $row['contacts'][] = $contact['kind']==='phone' ? '••• '.substr($contact['normalized'],-4)
                    : '•••'.strstr($contact['normalized'],'@');
            }
            $row['tasks'] = $this->db->query("SELECT id,title,due,version FROM tasks WHERE context_id=?
                AND state NOT IN ('done','cancelled') AND owner=? AND due IS NOT NULL ORDER BY due,id",
                [$row['number'],$row['owner']])->fetchAll();
            $row['events'] = [];
            if ($row['stage']) {
                $stage = $row['stage'];
                $counts[$stage] ??= ['count'=>0,'sum'=>0,'missing'=>0];
                $counts[$stage]['count']++;
                if ($row['amount']===null) $counts[$stage]['missing']++;
                else $counts[$stage]['sum'] += $row['amount'];
                $row['events'] = $this->db->query('SELECT * FROM deal_events WHERE deal=? ORDER BY sequence',[$row['id']])->fetchAll();
            }
            $visible[] = $row;
        }
        return [$visible,$counts];
    }

    public function profile(string $number, string $client, int $version, array $data): void
    {
        $this->db->atomic(function () use ($number,$client,$version,$data) {
            $lead = $this->visible($number);
            (new Access($this->db))->requireScope($this->actor,$lead,'team');
            if ($lead['client_id']!==$client || !$lead['client_name']) throw new DomainException('Обновите клиента');
            $kind = $data['kind'] ?? '';
            if (!in_array($kind,['person','company'],true)) throw new DomainException('Укажите тип клиента');
            $last = $this->db->query('SELECT version FROM profile_versions WHERE client_id=?',[$client])->fetchColumn();
            if ((int)$last!==$version) throw new DomainException('Обновите профиль');
            $this->db->query('INSERT INTO profile_versions VALUES(?,?,?,?) ON CONFLICT(client_id) DO UPDATE SET
                version=excluded.version,actor=excluded.actor,updated=excluded.updated',[$client,$version+1,$this->actor,time()]);
            $this->db->query('INSERT INTO client_profiles VALUES(?,?,?,?) ON CONFLICT(client_id) DO UPDATE SET
                kind=excluded.kind,details=excluded.details,consent=excluded.consent',
                [$client,$kind,trim($data['details'] ?? '') ?: null,trim($data['consent'] ?? '') ?: null]);
        });
    }

    public function create(string $number, int $version, array $data): int
    {
        return $this->db->atomic(function () use ($number,$version,$data) {
            $lead = $this->visible($number);
            $prior = $this->db->query('SELECT id FROM deals WHERE lead=?',[$number])->fetchColumn();
            if ($prior) return (int)$prior;
            if ($lead['version']!==$version) throw new DomainException('Обновите обращение');
            if ($lead['status']!=='qualified' || !$lead['owner'] || !$lead['client_id'] ||
                !$lead['client_name']) throw new DomainException('Нужно квалифицированное обращение с клиентом');
            $task = $this->db->query("SELECT 1 FROM tasks WHERE context_id=? AND id=? AND version=?
                AND owner=? AND due IS NOT NULL AND state NOT IN ('done','cancelled')",
                [$number,$data['task'] ?? '',$data['taskVersion'] ?? 0,$lead['owner']])->fetchColumn();
            if (!$task) throw new DomainException('Проверьте следующее действие');
            $amount = str_replace(',','.',trim($data['amount'] ?? ''));
            $cents = null;
            if ($amount!=='') {
                if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D',$amount,$matches)) throw new DomainException('Проверьте сумму');
                $cents = ((int)$matches[1])*100+(int)str_pad($matches[2] ?? '',2,'0');
            }
            $expected = $data['expected'] ?? '';
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$expected);
            if (!$date || $date->format('Y-m-d')!==$expected) throw new DomainException('Укажите дату');
            $prob = $data['probability'] ?? '';
            $basis = trim($data['basis'] ?? '');
            if ($prob!=='' && (!preg_match('/^(100|[1-9]?\d)$/D',(string)$prob) || $basis==='')) {
                throw new DomainException('Для вероятности от 0 до 100 укажите основание');
            }
            $this->db->query("INSERT INTO deals(lead,amount,probability,basis,subject,competitors,expected,stage)
                VALUES(?,?,?,?,?,?,?,'need')",[$number,$cents,$prob===''?null:(int)$prob,$basis,
                QualificationModel::required($data['subject'] ?? ''),$data['competitors'] ?? '',$expected]);
            $id = (int)$this->db->db->lastInsertId();
            $this->db->query("INSERT INTO deal_events VALUES(?,1,?,?,'need',NULL)",[$id,$this->actor,time()]);
            return $id;
        });
    }

    public function advance(int $id, int $version, string $next, string $reason=''): void
    {
        $this->db->atomic(function () use ($id,$version,$next,$reason) {
            $deal = $this->db->query('SELECT * FROM deals WHERE id=?',[$id])->fetch();
            if (!$deal) throw new DomainException('Нет доступа');
            $this->visible($deal['lead']);
            if ($deal['version']!==$version) throw new DomainException('Обновите карточку сделки');
            $allowed = self::NEXT[$deal['stage']] ?? null;
            if (!$allowed || !in_array($next,[$allowed,'lost'],true)) throw new DomainException('Этап недоступен');
            $loss = $next==='lost' ? QualificationModel::required($reason) : null;
            if (!$this->db->query('UPDATE deals SET version=version+1,stage=?,reason=? WHERE id=? AND version=?',
                [$next,$loss,$id,$version])->rowCount()) throw new DomainException('Обновите карточку сделки');
            $this->db->query('INSERT INTO deal_events VALUES(?,?,?,?,?,?)',[$id,$version+1,$this->actor,time(),$next,$loss]);
        });
    }
}
