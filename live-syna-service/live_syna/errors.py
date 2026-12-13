class ValidationError(ValueError):
    def __init__(self, field: str):
        super().__init__(field)
        self.field = field
