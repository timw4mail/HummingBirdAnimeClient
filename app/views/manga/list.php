<main class="media-list">
<?php if ($_->isAuthenticated()): ?>
<a class="bracketed" href="<?= $_->urlFromRoute('manga.add.get') ?>">Add Item</a>
<?php endif ?>
<?php if (empty($sections)): ?>
<h3>There's nothing here!</h3>
<?php else: ?>
	<br />
	<label>Filter: <input type='text' class='media-filter' /></label>
	<br />
	<?php foreach ($sections as $name => $items): ?>
	<h2><?= $name ?></h2>
	<?php if (empty($items)): ?>
		<h3>There's nothing here!</h3>
	<?php else: ?>
		<table class='media-wrap'>
			<thead>
				<tr>
					<?php if ($_->isAuthenticated()): ?>
					<td>&nbsp;</td>
					<?php endif ?>
					<th>Title</th>
					<th class='numeric'>Score</th>
					<th class='numeric'>Completed Chapters</th>
					<th>Attributes</th>
					<th>Type</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach($items as $item): ?>
				<tr id="manga-<?= $item['id'] ?>">
					<?php if($_->isAuthenticated()): ?>
					<td>
						<a class="bracketed" href="<?= $_->urlFromRoute('edit', [
							'controller' => 'manga',
							'id' => $item['id'],
							'status' => $name
						]) ?>">Edit</a>
					</td>
					<?php endif ?>
					<td class="align-left">
						<a href="<?= $_->urlFromRoute('manga.details', ['id' => $item['manga']['slug']]) ?>">
							<?= $item['manga']['title'] ?>
						</a>
						<?php foreach($item['manga']['titles'] as $title): ?>
	                        <br /><?= $title ?>
						<?php endforeach ?>
					</td>
					<td><?= $item['user_rating'] ?> / 10</td>
					<td><?= $item['chapters']['read'] ?> / <?= $item['chapters']['total'] ?></td>
					<td>
	                    <ul>
						<?php if ($item['reread'] > 0): ?>
							<li>Reread <?= $_->formatReconsumeCount((int) $item['reread']) ?></li>
						<?php endif ?>
						<?php if ($item['rereading']): ?>
							<li>Rereading</li>
						<?php endif ?>
	                    </ul>
					</td>
					<td><?= $item['manga']['type'] ?></td>
				</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	<?php endif ?>
	<?php endforeach ?>
<?php endif ?>
</main>
<script defer="defer" src="<?= $_->assetUrl('js/tables.min.js') ?>"></script>
