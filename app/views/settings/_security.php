<?php
// Higher scoped variables:
// $fields
// $hiddenFields
// $nestedPrefix
// $section
?>

<?php foreach ($fields as $name => $field): ?>
	<?php if ($field['type'] === 'subfield'): ?>
		<section>
			<h4><?= $field['title'] ?></h4>
			<?php foreach ($field['fields'] as $subKey => $subField): ?>
				<?php if (($subField['type'] ?? '') === 'subfield'): ?>
					<section>
						<h5><?= $subField['title'] ?></h5>
						<?php foreach ($subField['fields'] as $leafKey => $leafField): ?>
							<?php
								$fieldName = "{$nestedPrefix}[{$section}][{$name}][{$subKey}][{$leafKey}]";
								$savedField = $field;
								$field = $leafField;
							?>
							<?php include '_field.php'; ?>
							<?php $field = $savedField; ?>
						<?php endforeach ?>
					</section>
				<?php else: ?>
					<?php
						$fieldName = "{$nestedPrefix}[{$section}][{$name}][{$subKey}]";
						$savedField = $field;
						$field = $subField;
					?>
					<?php include '_field.php'; ?>
					<?php $field = $savedField; ?>
				<?php endif ?>
			<?php endforeach ?>
		</section>
	<?php else: ?>
		<?php $fieldName = "{$nestedPrefix}[{$section}][{$name}]"; ?>
		<?php if (! empty($field['display'])): ?>
			<?php include '_field.php'; ?>
		<?php else: ?>
			<?php $hiddenFields[] = $_->h->field($fieldName, $field); ?>
		<?php endif ?>
	<?php endif ?>
<?php endforeach ?>
