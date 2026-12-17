<h2>Еженедельные задачи</h2>
<section><form method="post"><?= fields('tick') ?>
<label>Задача-образец<select name="template" required><?= options(array_column($all,'title','id'),null) ?></select></label>
<label>Дата недели<input type="date" name="day" required value="<?= date('Y-m-d') ?>"></label><button>Создать на неделю</button>
</form><small>Повторный запуск для того же образца и недели откроет уже созданную задачу.</small></section>
<h2>Технические проверки</h2>
<section><form method="post"><?= fields('observe') ?><input type="hidden" name="event" value="<?= bin2hex(random_bytes(16)) ?>">
<label>Ресурс<input name="resource" placeholder="/catalog" required></label>
<label>Проверка<input name="check" placeholder="Доступность" required></label>
<label>Код<input name="code" placeholder="503" required></label>
<button name="state" value="failed">Зарегистрировать сбой</button></form></section>
<?php foreach ($db->query('SELECT * FROM issues WHERE team=?',[$policy->team]) as $issue): ?>
<section><strong><?= esc($issue['resource'].' · '.$issue['check_name'].' · '.$issue['code']) ?></strong>
<p><?= ['failed'=>'Открыта','pending'=>'Восстановление ожидает проверки','confirmed'=>'Закрыто после проверки'][$issue['status']] ?></p>
<?php if ($issue['status']!=='confirmed'): ?><form method="post"><?= fields('observe') ?><input type="hidden" name="event" value="<?= bin2hex(random_bytes(16)) ?>">
<?php foreach (['resource'=>'resource','check'=>'check_name','code'=>'code'] as $k=>$field): ?><input type="hidden" name="<?= $k ?>" value="<?= esc($issue[$field]) ?>"><?php endforeach ?>
<?php if ($issue['status']==='failed'): ?><button name="state" value="pending">Сообщить о восстановлении</button>
<?php else: ?><button name="state" value="confirmed">Проверено, закрыть</button><?php endif ?></form><?php endif ?></section>
<?php endforeach ?>
