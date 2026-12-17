<?php
use ITS\CRM\SalesService;
[$records,$totals] = (new SalesService($db,$actor))->list($_GET);
$money = static fn($n)=>$n===null?'Сумма не указана':number_format($n/100,2,',',' ').' ₽';
?>
<h1>Клиенты и сделки</h1>
<form method="get"><input type="hidden" name="sales" value="1">
<label>Клиент или предложение<input name="q" type="search" value="<?= esc($_GET['q'] ?? '') ?>"></label>
<label>Менеджер<select name="manager"><?= options([''=>'Все',12=>'Анна',13=>'Михаил'],$_GET['manager'] ?? '') ?></select></label>
<label>Этап<select name="stage"><?= options([''=>'Все этапы']+SalesService::STAGES,$_GET['stage'] ?? '') ?></select></label>
<button>Найти</button><a href="/?sales=1">Сбросить</a></form>
<div class="metrics">
<?php foreach (SalesService::STAGES as $key=>$label): $m=$totals[$key] ?? ['count'=>0,'sum'=>0,'missing'=>0]; ?>
<a class="metric" href="/?<?= esc(http_build_query(['stage'=>$key]+$_GET)) ?>"><?= esc($label) ?><strong><?= $m['count'] ?></strong>
<?= $m['count']>$m['missing'] ? $money($m['sum']) : '—' ?>
<?php if ($m['missing']): ?><small>Без суммы · <?= $m['missing'] ?></small><?php endif ?></a>
<?php endforeach ?></div>
<small>Суммы отражают ожидания по сделкам. Оплата учитывается отдельно.</small>
<?php if (!$records): ?>
<section>Нет доступных клиентов по этим условиям. <a href="/">Перейти к обращениям</a>
<?php if ($actor===11): ?><p>Для примера откройте <a href="/?id=14">обращение №14</a> и подтвердите связь с клиентом.</p><?php endif ?></section>
<?php endif ?>
<?php foreach ($records as $r): $n=$r['number']; ?>
<section>
<h2><a href="/?sales=1&amp;client=<?= esc($r['client_id']) ?>"><?= esc($r['name']) ?></a> · <a href="/?id=<?= esc($n) ?>">Обращение №<?= esc($n) ?></a></h2>
<small><?= esc(implode(' · ',$r['contacts'])) ?> · <?= esc($people[$r['owner']] ?? 'Не назначен') ?> · <?= esc($states[$r['status']]) ?></small>
<details><summary>Данные клиента</summary>
<p><?= esc(['person'=>'Физическое лицо','company'=>'Компания'][$r['profile']] ?? 'Тип не указан') ?> · <?= esc($r['details'] ?? 'Реквизиты не заполнены') ?> · Согласие — <?= esc($r['consent'] ?? 'нет сведений') ?></p>
<?php if ($actor===11): ?>
<form method="post"><?= fields('profile',$r['profile_version']) ?>
<input type="hidden" name="client" value="<?= esc($r['client_id']) ?>"><input type="hidden" name="lead" value="<?= esc($n) ?>">
<label>Тип<select name="kind" required><?= options([''=>'Выберите','person'=>'Физическое лицо','company'=>'Компания'],$r['profile']) ?></select></label>
<label>Реквизиты<input name="details" value="<?= esc($r['details']) ?>"></label>
<label>Сведения о согласии<input name="consent" value="<?= esc($r['consent']) ?>"></label>
<button>Сохранить профиль</button></form><?php endif ?></details>
<p><?= esc($r['need']) ?></p>
<?php foreach ($r['tasks'] as $task): ?><p>Следующий шаг · <?= esc($task['title']) ?> · <?= date('d.m.Y H:i',$task['due']) ?> МСК</p><?php endforeach ?>
<?php if ($r['id']): ?>
<?php if ($ordersEnabled): ?><a href="/?orders=1&amp;deal=<?= $r['id'] ?>">КП и заказы</a><?php endif ?>
<h3><?= esc($r['subject']) ?> · <?= esc(SalesService::STAGES[$r['stage']]) ?> · <?= $money($r['amount']) ?></h3>
<p>Ожидаемая дата · <?= esc($r['expected']) ?> <?= $r['probability']!==null?' · '.esc($r['probability'].'% · '.$r['basis']):'' ?></p>
<?php if ($r['competitors']): ?><p>Конкуренты · <?= esc($r['competitors']) ?></p><?php endif ?>
<?php if ($r['reason']): ?><p>Причина потери · <?= esc($r['reason']) ?></p><?php endif ?>
<?php if (isset(SalesService::NEXT[$r['stage']])): $next=SalesService::NEXT[$r['stage']]; ?>
<form method="post"><?= fields('stage',$r['version']) ?><input type="hidden" name="deal" value="<?= $r['id'] ?>">
<button name="next" value="<?= $next ?>">Перевести → <?= esc(SalesService::STAGES[$next]) ?></button>
<label>Причина потери<input name="reason"></label><button name="next" value="lost">Отметить проигрыш</button></form>
<?php endif ?>
<details><summary>История этапов</summary><?php foreach ($r['events'] as $e): ?>
<p><?= date('d.m.Y H:i',$e['happened']) ?> · <?= esc($people[$e['actor']].' · '.SalesService::STAGES[$e['stage']].' '.$e['reason']) ?></p>
<?php endforeach ?></details>
<?php elseif ($r['status']==='qualified' && $r['tasks']): $first=$r['tasks'][0]; ?>
<form method="post"><?= fields('deal',$r['lead_version']) ?>
<input type="hidden" name="lead" value="<?= esc($n) ?>"><input type="hidden" name="task" value="<?= esc($first['id']) ?>">
<input type="hidden" name="taskVersion" value="<?= $first['version'] ?>">
<label>Предмет предложения<input name="subject" required value="<?= esc($r['need']) ?>"></label>
<label>Сумма, ₽<input inputmode="decimal" name="amount"></label>
<label>Ожидаемая дата<input name="expected" type="date" required></label>
<label>Вероятность, %<input name="probability" type="number" min="0" max="100"></label>
<label>Основание оценки<input name="basis"></label><label>Конкуренты<input name="competitors"></label>
<button>Создать сделку</button></form>
<?php else: ?><small>Для сделки нужны квалификация и открытая задача со сроком.</small><?php endif ?>
</section><?php endforeach ?>
