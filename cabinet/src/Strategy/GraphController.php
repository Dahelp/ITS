<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class GraphController
{
    private GraphService $graph;

    public function __construct(private Policy $p)
    {
        $this->graph = new GraphService($p);
    }

    public function change(string $action, array $data, string $id, int $version): string
    {
        switch ($action) {
            case 'goal': $this->graph->goal($data); break;
            case 'initiative': $this->graph->initiative($data); break;
            case 'create': return $this->graph->create($data);
            case 'edit': $this->graph->edit($id,$version,$data); break;
            case 'edge':
            case 'unlink':
                $this->graph->edge($id,$data['predecessor'] ?? '',$version,$action==='unlink');
                break;
            default: throw new DomainException('Неизвестная операция');
        }
        return $id;
    }
}
