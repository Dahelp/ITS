<?php
[$status,$card] = $api->handle($actor,$id,'read');
if ($status !== 200) {
    echo '<p>Обращение недоступно.</p>';
    return;
}
$v = $card['version'];
$open = $card['status'] !== 'closed';
$taskLabels = ['ready'=>'К работе','active'=>'В работе','done'=>'Выполнено','cancelled'=>'Отменено','blocked'=>'Заблокировано'];
?>
<a href="?<?= esc(http_build_query($filter)) ?>">← К выборке</a>
<h1>Обращение № <?= esc($id) ?></h1>
<p><?= esc($states[$card['status']]) ?> · <?= esc($people[$card['owner']] ?? 'Без назначения') ?> · <?= esc($card['phone']) ?> · <?= esc($sources[$card['source']] ?? $card['source']) ?></p>
<?php if ($card['product']): ?><p><?= esc($card['product']['name']) ?> × <?= esc($card['quantity']) ?>
<?php if (isset($card['product']['sku'],$card['product']['price'])): ?>
· <?= esc($card['product']['sku']) ?> · <?= number_format((float)$card['product']['price'],2,',',' ') ?> ₽ за шт.
<?php endif ?></p><?php endif ?>
<?php if ($card['need']): ?><p>Потребность — <?= esc($card['need']) ?></p><?php endif ?>
<?php if ($card['reason']): ?><p>Причина закрытия — <?= esc($card['reason']) ?></p><?php endif ?>
<?php if ($card['client_id']): ?><p>Клиент — <?= esc($card['client_name']) ?> <?php if ($salesEnabled): ?><a href="/?sales=1&amp;client=<?= esc($card['client_id']) ?>">К сделкам</a><?php endif ?></p><?php endif ?>
<?php if ($actor === 11 && $open): ?>
<section><h2>Назначение и клиент</h2>
<form method="post"><?= fields('assign',$v) ?>
<label>Менеджер<select name="owner"><?= options([12=>'Анна',13=>'Михаил'],$card['owner']) ?></select></label><button>Назначить</button></form>
<?php [, $candidates] = $api->handle($actor,$id,'candidates'); ?>
<?php if ($candidates): ?><form method="post"><?= fields('link-client',$v) ?>
<label>Совпадения контактов<select name="candidateId" required><option value="">Выберите клиента</option>
<?php foreach ($candidates as $candidate): ?><option value="<?= esc($candidate['id']) ?>"><?= esc($candidate['name']) ?> · <?= esc(implode(', ',$candidate['matches'])) ?></option><?php endforeach ?>
</select></label><button>Подтвердить связь</button></form><?php endif ?>
<form method="post"><?= fields('link-client',$v) ?><label>Новый клиент<input name="newClient" maxlength="160" required></label><button>Создать и связать</button></form>
</section>
<?php endif ?>
<?php if ($card['owner'] && $card['status']==='new'): ?>
<form method="post"><?= fields('transition',$v) ?><button name="status" value="working">Взять в работу</button></form>
<?php elseif ($card['status']==='working'): ?>
<section><h2>Квалификация</h2><form method="post"><?= fields('transition',$v) ?>
<input type="hidden" name="owner" value="<?= (int)$card['owner'] ?>">
<label>Потребность<input required name="need"></label><label>Следующее действие<input required name="title" maxlength="240"></label>
<label>Срок, МСК<input required type="datetime-local" name="due"></label>
<button name="status" value="qualified">Квалифицировать</button></form></section>
<?php endif ?>
<?php foreach ($card['tasks'] as $task): ?>
<section><h2><?= esc($task['title']) ?></h2>
<?= esc($taskLabels[$task['state']] ?? $task['state']) ?> · <?= esc($people[$task['owner']] ?? '') ?> · <?= date('d.m.Y H:i',$task['due']) ?> МСК
<?php if ($actor===$task['owner'] && in_array($task['state'],['ready','active'],true)): ?>
<form method="post"><?= fields('task',$task['version']) ?><input type="hidden" name="task" value="<?= esc($task['id']) ?>">
<?php if ($task['state']==='ready'): ?><button name="state" value="active">Начать задачу</button>
<?php else: ?><label>Результат<input required name="result"></label><button name="state" value="done">Завершить задачу</button><?php endif ?></form>
<?php endif ?></section>
<?php endforeach ?>
<?php if ($open): ?><details><summary>Закрыть обращение</summary><form method="post"><?= fields('transition',$v) ?>
<label>Причина<input required name="reason"></label><button name="status" value="closed">Закрыть</button></form></details><?php endif ?>
<section><h2>История</h2>
<?php if (!$card['history']): ?>Пока нет изменений<?php endif ?>
<?php foreach ($card['history'] as $event):
$code = $event['change_code'];
$label = match (true) {
    str_starts_with($code,'assign.')=>'Назначение · '.($people[(int)substr(strstr($code,'>'),1)] ?? ''),
    str_starts_with($code,'create.')=>'Создан клиент',
    str_starts_with($code,'link.')=>'Подтверждена связь с клиентом',
    $code==='automation.dispatch'=>'Команда добавлена в очередь автоматизации',
    $code==='sla.overdue'=>'Напоминание о просрочке в разделе «Мой день»',
    default=>['new>working'=>'Принято в работу','working>qualified'=>'Квалификация','created'=>'Создана задача',
        'ready>active'=>'Начата задача','active>done'=>'Задача выполнена','lead.created'=>'Заявка принята'][$code]
        ?? (str_ends_with($code,'>closed')?'Обращение закрыто':$code)
}; ?>
<p><?= date('d.m.Y H:i:s',$event['happened']) ?> · <?= esc($people[$event['actor']] ?? 'Система') ?> · <?= esc($label) ?></p>
<?php endforeach ?></section>
