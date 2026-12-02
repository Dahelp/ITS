<!-- B2B block: collapsed by default (category only) -->
		<div class="category-b2b container">
			<div class="category-b2b__bar">
				<button
				class="category-b2b__btn"
				type="button"      
				data-bs-target="#b2bCategoryBlock"
				aria-expanded="false"
				aria-controls="b2bCategoryBlock"
				>
				Для юрлиц и оптовых клиентов
				<span class="category-b2b__chev" aria-hidden="true"></span>
				</button>
			</div>

			<div class="collapse category-b2b__collapse" id="b2bCategoryBlock">
				<div class="category-b2b__panel">
				<div class="bnr-catalog">
					<div class="col-md-2 bnr-bk1">
					<img <?= in_array(($controller ?? ''), ['Product','Main','Cross','Technics'], true) ? 'loading="lazy" decoding="async" fetchpriority="low" ' : '' ?>src="images/banner-1.webp" width="691" height="656" alt="шины для спецтехники" title="купить шины для погрузчика" />
					</div>

					<div class="col-md-7 bnr-bk2">
					<ul class="bnr-info">
						<li class="bnr-inner"><i class="far fa-credit-card"></i><span>Оплачивайте заказы переводом с расчётного счёта или банковской картой</span></li>
						<li class="bnr-inner"><i class="far fa-badge-percent"></i><span>Возмещайте НДС до 22%</span></li>
						<li class="bnr-inner"><i class="far fa-receipt"></i><span>Получайте комплект документов в ЭДО, на электронную почту или в бумажном виде</span></li>
					</ul>
					</div>

					<div class="col-md-3 bnr-bk3">
					<div class="bk3-p">Зарегистрируйте личный кабинет, получите больше возможностей</div>
					<div class="bnr-btn"><a href="user/signup" class="btn btn-danger">Добавить компанию</a></div>
					</div>
				</div>
				</div>
			</div>
		</div>
		<!-- /B2B block -->